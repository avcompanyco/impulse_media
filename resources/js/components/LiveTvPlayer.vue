<script setup lang="ts">
import {
    ref,
    computed,
    watch,
    onMounted,
    onUnmounted,
    nextTick,
} from 'vue';

export interface LiveChannel {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    theme_genre?: string | null;
    vast_tag_url?: string | null;
    channel_number?: number;
    is_active?: boolean;
}

export interface LiveBlock {
    mode: 'content' | 'ad_pod' | 'idle' | string;
    playback_offset_seconds: number;
    seconds_remaining: number;
    pod_number?: number;
    pod_index?: number;
    block_index?: number;
    block_number?: number;
    vast_tag_url?: string | null;
    video_url?: string | null;
    stream_url?: string | null;
    hls_url?: string | null;
    poster_url?: string | null;
    slot_start_utc?: string;
    slot_end_utc?: string;
}

export interface NowPlayingProgram {
    id?: number;
    content_id?: number;
    title: string;
    description?: string | null;
    synopsis?: string | null;
    type?: string | null;
    genre?: string | null;
    thumbnail_url?: string | null;
    poster_url?: string | null;
    video_url?: string | null;
    stream_url?: string | null;
    hls_url?: string | null;
    media_url?: string | null;
    duration_seconds?: number | null;
    ppv_price?: number | null;
    allow_membership?: boolean;
    watch_url?: string | null;
    slot_start?: string | null;
    slot_end?: string | null;
    start_time_utc?: string | null;
    end_time_utc?: string | null;
}

export interface UpNextProgram {
    id?: number;
    hour_slot?: number;
    title: string;
    description?: string | null;
    type?: string | null;
    genre?: string | null;
    thumbnail_url?: string | null;
    poster_url?: string | null;
    slot_start?: string | null;
    slot_end?: string | null;
    start_time_utc?: string | null;
    end_time_utc?: string | null;
}

export interface LiveState {
    server_time_utc: string;
    current_block: LiveBlock;
    now_playing: NowPlayingProgram | null;
    up_next: UpNextProgram[];
}

export interface PublicAdCampaign {
    campaign_id: number;
    campaign_name?: string;
    company_name?: string | null;
    media_url: string;
    media_type: 'video' | 'image' | string;
}

const props = withDefaults(
    defineProps<{
        channel: LiveChannel;
        liveState: LiveState;
        publicAdCampaigns?: PublicAdCampaign[];
        channels?: LiveChannel[];
        isSwitching?: boolean;
    }>(),
    {
        publicAdCampaigns: () => [],
        channels: () => [],
        isSwitching: false,
    },
);

const emit = defineEmits<{
    'request-resync': [];
    'channel-switch': [slug: string];
}>();

// ─── LocalStorage Persistence Keys ───
const STORAGE_MUTED_KEY = 'impulse_livetv_muted';
const STORAGE_VOLUME_KEY = 'impulse_livetv_volume';

// ─── Player Refs & State ───
const containerRef = ref<HTMLDivElement | null>(null);
const videoRef = ref<HTMLVideoElement | null>(null);
const adVideoRef = ref<HTMLVideoElement | null>(null);
const imaAdContainerRef = ref<HTMLDivElement | null>(null);

// Browser autoplay compliance: ALWAYS start muted on initial mount until user interacts
const isMuted = ref<boolean>(true);
const hasUserInteracted = ref<boolean>(false);
const volume = ref<number>(0.85);
const isPlaying = ref<boolean>(false);
const isBuffering = ref<boolean>(false);
const isFullscreen = ref<boolean>(false);
const controlsVisible = ref<boolean>(true);
const seekLockedNotice = ref<boolean>(false);
const streamError = ref<string | null>(null);

// ─── Master-Clock & Block Countdown State ───
const remainingSeconds = ref<number>(Math.max(0, Math.floor(props.liveState?.current_block?.seconds_remaining ?? 0)));
const expectedOffsetSeconds = ref<number>(Math.max(0, Math.floor(props.liveState?.current_block?.playback_offset_seconds ?? 0)));
let masterTickTimer: ReturnType<typeof setInterval> | null = null;
let controlsHideTimer: ReturnType<typeof setTimeout> | null = null;
let seekNoticeTimer: ReturnType<typeof setTimeout> | null = null;
let resyncCooldownTimer: ReturnType<typeof setTimeout> | null = null;
let hasRequestedResync = false;
let isProgrammaticSeek = false;

// ─── HLS Instance ───
let hlsInstance: any = null;
let hlsScriptPromise: Promise<any> | null = null;

// ─── Commercial Break / Ad Waterfall State ───
const adTier = ref<'none' | 'ima' | 'internal' | 'slate'>('none');
const currentAd = ref<PublicAdCampaign | null>(null);
const adRotationIndex = ref<number>(0);
let adImageTimer: ReturnType<typeof setTimeout> | null = null;
let vastTimeoutTimer: ReturnType<typeof setTimeout> | null = null;
let imaAdsLoader: any = null;
let imaAdsManager: any = null;
let imaAdDisplayContainer: any = null;

// ─── Computed Helpers ───
const currentMode = computed(() => props.liveState?.current_block?.mode || 'content');
const isAdPodMode = computed(() => currentMode.value === 'ad_pod');

const podNumber = computed(() => {
    const block = props.liveState?.current_block;
    return block?.pod_number ?? block?.pod_index ?? block?.block_number ?? block?.block_index ?? 1;
});

const activeProgramTitle = computed(() => {
    return props.liveState?.now_playing?.title || props.channel.name;
});

const activeProgramPoster = computed(() => {
    return (
        props.liveState?.current_block?.poster_url ||
        props.liveState?.now_playing?.poster_url ||
        props.liveState?.now_playing?.thumbnail_url ||
        undefined
    );
});

const activeVideoUrl = computed(() => {
    const block = props.liveState?.current_block;
    const np = props.liveState?.now_playing;
    return (
        block?.hls_url ||
        block?.stream_url ||
        block?.video_url ||
        np?.hls_url ||
        np?.stream_url ||
        np?.video_url ||
        np?.media_url ||
        ''
    );
});

const activeVastTagUrl = computed(() => {
    return props.liveState?.current_block?.vast_tag_url || props.channel?.vast_tag_url || '';
});

const formattedRemaining = computed(() => formatMMSS(remainingSeconds.value));

function formatMMSS(totalSec: number): string {
    const clamped = Math.max(0, Math.floor(totalSec));
    const hrs = Math.floor(clamped / 3600);
    const mins = Math.floor((clamped % 3600) / 60);
    const secs = clamped % 60;
    if (hrs > 0) {
        return `${hrs}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

// ─── Storage Helpers ───
function loadAudioPreferences() {
    try {
        const savedVol = localStorage.getItem(STORAGE_VOLUME_KEY);
        if (savedVol !== null) {
            const parsed = parseFloat(savedVol);
            if (!Number.isNaN(parsed) && parsed >= 0 && parsed <= 1) {
                volume.value = parsed > 0 ? parsed : 0.85;
            }
        }
    } catch {
        // Ignore storage restrictions
    }
}

function saveAudioPreferences() {
    try {
        localStorage.setItem(STORAGE_MUTED_KEY, String(isMuted.value));
        localStorage.setItem(STORAGE_VOLUME_KEY, String(volume.value));
    } catch {
        // Ignore storage restrictions
    }
}

function getPreferredMutedAfterInteraction(): boolean {
    if (!hasUserInteracted.value) return true;
    try {
        const saved = localStorage.getItem(STORAGE_MUTED_KEY);
        if (saved === 'false') return false;
        if (saved === 'true') return true;
    } catch {
        // Ignore
    }
    return isMuted.value;
}

// ─── User Audio Actions ───
function enableSoundFromPill() {
    hasUserInteracted.value = true;
    isMuted.value = false;
    if (volume.value <= 0) volume.value = 0.85;
    applyMuteAndVolumeToActiveMedia();
    saveAudioPreferences();
}

function toggleMute() {
    hasUserInteracted.value = true;
    isMuted.value = !isMuted.value;
    if (!isMuted.value && volume.value <= 0) {
        volume.value = 0.85;
    }
    applyMuteAndVolumeToActiveMedia();
    saveAudioPreferences();
}

function handleVolumeInput(event: Event) {
    hasUserInteracted.value = true;
    const target = event.target as HTMLInputElement;
    const newVol = Math.max(0, Math.min(1, parseFloat(target.value) || 0));
    volume.value = newVol;
    isMuted.value = newVol === 0;
    applyMuteAndVolumeToActiveMedia();
    saveAudioPreferences();
}

function applyMuteAndVolumeToActiveMedia() {
    const targetVol = isMuted.value ? 0 : volume.value;
    if (videoRef.value) {
        videoRef.value.muted = isMuted.value;
        videoRef.value.volume = volume.value;
    }
    if (adVideoRef.value) {
        adVideoRef.value.muted = isMuted.value;
        adVideoRef.value.volume = volume.value;
    }
    if (imaAdsManager && typeof imaAdsManager.setVolume === 'function') {
        try {
            imaAdsManager.setVolume(targetVol);
        } catch {
            // Ignore IMA volume errors
        }
    }
}

// ─── HLS.js Loader ───
function ensureHlsJs(): Promise<any> {
    if (typeof window === 'undefined') return Promise.resolve(null);
    if ((window as any).Hls) return Promise.resolve((window as any).Hls);
    if (hlsScriptPromise) return hlsScriptPromise;

    hlsScriptPromise = new Promise((resolve) => {
        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/hls.js@1.5.15/dist/hls.min.js';
        script.async = true;
        script.onload = () => resolve((window as any).Hls || null);
        script.onerror = () => resolve(null);
        document.head.appendChild(script);
    });

    return hlsScriptPromise;
}

function destroyHls() {
    if (hlsInstance) {
        try {
            hlsInstance.destroy();
        } catch {
            // Ignore
        }
        hlsInstance = null;
    }
}

// ─── Content Playback Engine ───
async function setupContentPlayback() {
    cleanupAds();
    streamError.value = null;

    await nextTick();
    const video = videoRef.value;
    if (!video) return;

    const url = activeVideoUrl.value;
    if (!url) {
        destroyHls();
        video.removeAttribute('src');
        video.load();
        isPlaying.value = false;
        return;
    }

    destroyHls();

    const shouldMute = getPreferredMutedAfterInteraction();
    isMuted.value = shouldMute;
    video.muted = shouldMute;
    video.volume = volume.value;

    const isHlsSource = url.toLowerCase().includes('.m3u8');

    if (isHlsSource && !video.canPlayType('application/vnd.apple.mpegurl')) {
        const Hls = await ensureHlsJs();
        if (Hls && Hls.isSupported()) {
            hlsInstance = new Hls({
                enableWorker: true,
                lowLatencyMode: true,
            });
            hlsInstance.loadSource(url);
            hlsInstance.attachMedia(video);
            hlsInstance.on(Hls.Events.MANIFEST_PARSED, () => {
                seekToMasterOffset();
                attemptAutoplay(video);
            });
            hlsInstance.on(Hls.Events.ERROR, (_event: any, data: any) => {
                if (data?.fatal) {
                    streamError.value = 'Live stream temporarily interrupted. Resyncing...';
                    isBuffering.value = false;
                }
            });
            return;
        }
    }

    video.src = url;
    video.load();
}

function getLoopSafeTargetOffset(video: HTMLVideoElement, rawOffset: number): number {
    const safeOffset = Math.max(0, rawOffset);
    if (Number.isFinite(video.duration) && video.duration > 2) {
        const modded = safeOffset % video.duration;
        return Math.min(modded, Math.max(0, video.duration - 0.5));
    }
    return safeOffset;
}

function seekToMasterOffset() {
    const video = videoRef.value;
    if (!video) return;

    const offset = Math.max(0, Number(props.liveState?.current_block?.playback_offset_seconds ?? 0));
    expectedOffsetSeconds.value = offset;

    if (offset > 0) {
        const target = getLoopSafeTargetOffset(video, offset);
        isProgrammaticSeek = true;
        try {
            video.currentTime = target;
        } catch {
            // Ignore seek failure before readyState
        }
        setTimeout(() => {
            isProgrammaticSeek = false;
        }, 350);
    }
}

function onContentVideoEnded() {
    const video = videoRef.value;
    if (!video || isAdPodMode.value || remainingSeconds.value <= 1) return;

    // Loop shorter assets seamlessly within the active 10-minute broadcast block
    isProgrammaticSeek = true;
    try {
        video.currentTime = 0;
    } catch {
        // Ignore seek failure
    }
    attemptAutoplay(video);
    setTimeout(() => {
        isProgrammaticSeek = false;
    }, 350);
}

function attemptAutoplay(video: HTMLVideoElement) {
    video.muted = isMuted.value;
    video.volume = volume.value;
    const playPromise = video.play();
    if (playPromise && typeof playPromise.catch === 'function') {
        playPromise.catch(() => {
            // Fallback to muted if browser blocks unmuted autoplay
            isMuted.value = true;
            video.muted = true;
            video.play().catch(() => {
                isPlaying.value = false;
            });
        });
    }
}

function onLoadedMetadata() {
    const video = videoRef.value;
    if (!video || isAdPodMode.value) return;
    seekToMasterOffset();
    attemptAutoplay(video);
}

function onVideoSeeking() {
    if (isProgrammaticSeek || isAdPodMode.value) return;
    const video = videoRef.value;
    if (!video) return;

    // Lock forward-seeking (and arbitrary scrubbing) during live broadcast
    const liveTarget = getLoopSafeTargetOffset(video, expectedOffsetSeconds.value);
    if (video.currentTime > liveTarget + 3 || Math.abs(video.currentTime - liveTarget) > 6) {
        isProgrammaticSeek = true;
        video.currentTime = liveTarget;
        showSeekLockNotice();
        setTimeout(() => {
            isProgrammaticSeek = false;
        }, 300);
    }
}

function showSeekLockNotice() {
    seekLockedNotice.value = true;
    if (seekNoticeTimer) clearTimeout(seekNoticeTimer);
    seekNoticeTimer = setTimeout(() => {
        seekLockedNotice.value = false;
    }, 2600);
}

function onVideoWaiting() {
    isBuffering.value = true;
}

function onVideoCanPlay() {
    isBuffering.value = false;
    streamError.value = null;
}

function onVideoPlay() {
    isPlaying.value = true;
    isBuffering.value = false;
}

function onVideoPause() {
    isPlaying.value = false;
}

function onVideoError() {
    isBuffering.value = false;
    streamError.value = 'Unable to load stream media right now.';
}

// ─── 40/20 Commercial Break Waterfall ───
async function startCommercialBreak() {
    // Pause main program video while in commercial pod
    if (videoRef.value) {
        videoRef.value.pause();
    }
    destroyHls();
    cleanupAds();

    const vastUrl = activeVastTagUrl.value;
    const googleIma = typeof window !== 'undefined' ? (window as any).google?.ima : null;

    // Tier 1: Google IMA / AdSense for Video VAST
    if (vastUrl && googleIma) {
        adTier.value = 'ima';
        await nextTick();
        try {
            const started = initGoogleImaVast(googleIma, vastUrl);
            if (started) return;
        } catch {
            // Fall through to Tier 2
        }
    }

    // Tier 2: Internal AdCampaign Rotation or Promo Slate
    startTier2InternalAds();
}

function initGoogleImaVast(ima: any, vastTagUrl: string): boolean {
    const container = imaAdContainerRef.value;
    if (!container) return false;

    container.innerHTML = '';

    // Timeout guard in case VAST server hangs
    vastTimeoutTimer = setTimeout(() => {
        if (adTier.value === 'ima') {
            cleanupImaOnly();
            startTier2InternalAds();
        }
    }, 4500);

    imaAdDisplayContainer = new ima.AdDisplayContainer(container);
    imaAdDisplayContainer.initialize();

    imaAdsLoader = new ima.AdsLoader(imaAdDisplayContainer);

    imaAdsLoader.addEventListener(
        ima.AdsManagerLoadedEvent.Type.ADS_MANAGER_LOADED,
        (adsManagerLoadedEvent: any) => {
            if (vastTimeoutTimer) {
                clearTimeout(vastTimeoutTimer);
                vastTimeoutTimer = null;
            }
            const adsRenderingSettings = new ima.AdsRenderingSettings();
            adsRenderingSettings.restoreCustomPlaybackStateOnAdBreakComplete = true;

            imaAdsManager = adsManagerLoadedEvent.getAdsManager(videoRef.value || container, adsRenderingSettings);
            imaAdsManager.setVolume(isMuted.value ? 0 : volume.value);

            imaAdsManager.addEventListener(ima.AdErrorEvent.Type.AD_ERROR, () => {
                cleanupImaOnly();
                startTier2InternalAds();
            });

            imaAdsManager.addEventListener(ima.AdEvent.Type.ALL_ADS_COMPLETED, () => {
                cleanupImaOnly();
                if (remainingSeconds.value > 2 && isAdPodMode.value) {
                    startTier2InternalAds();
                }
            });

            try {
                const width = container.clientWidth || 640;
                const height = container.clientHeight || 360;
                imaAdsManager.init(width, height, ima.ViewMode.NORMAL);
                imaAdsManager.start();
            } catch {
                cleanupImaOnly();
                startTier2InternalAds();
            }
        },
        false,
    );

    imaAdsLoader.addEventListener(
        ima.AdErrorEvent.Type.AD_ERROR,
        () => {
            if (vastTimeoutTimer) {
                clearTimeout(vastTimeoutTimer);
                vastTimeoutTimer = null;
            }
            cleanupImaOnly();
            startTier2InternalAds();
        },
        false,
    );

    const adsRequest = new ima.AdsRequest();
    adsRequest.adTagUrl = vastTagUrl;
    adsRequest.linearAdSlotWidth = container.clientWidth || 640;
    adsRequest.linearAdSlotHeight = container.clientHeight || 360;
    imaAdsLoader.requestAds(adsRequest);

    return true;
}

function startTier2InternalAds() {
    cleanupImaOnly();
    const campaigns = props.publicAdCampaigns || [];
    if (campaigns.length === 0) {
        adTier.value = 'slate';
        currentAd.value = null;
        return;
    }

    adTier.value = 'internal';
    playNextInternalAd();
}

function playNextInternalAd() {
    if (adImageTimer) {
        clearTimeout(adImageTimer);
        adImageTimer = null;
    }

    const campaigns = props.publicAdCampaigns || [];
    if (campaigns.length === 0 || !isAdPodMode.value) {
        adTier.value = 'slate';
        currentAd.value = null;
        return;
    }

    const idx = adRotationIndex.value % campaigns.length;
    adRotationIndex.value = (idx + 1) % campaigns.length;
    const ad = campaigns[idx];
    currentAd.value = ad;

    // Track impression
    if (ad.campaign_id) {
        trackAdImpression(ad.campaign_id);
    }

    if (ad.media_type === 'image') {
        const displayMs = Math.min(10000, Math.max(3000, remainingSeconds.value * 1000));
        adImageTimer = setTimeout(() => {
            if (isAdPodMode.value && remainingSeconds.value > 1) {
                playNextInternalAd();
            }
        }, displayMs);
    } else {
        nextTick(() => {
            const adVid = adVideoRef.value;
            if (!adVid) return;
            try {
                adVid.currentTime = 0;
            } catch {
                // Ignore if metadata not loaded yet
            }
            adVid.muted = isMuted.value;
            adVid.volume = volume.value;
            adVid.play().catch(() => {
                isMuted.value = true;
                adVid.muted = true;
                adVid.play().catch(() => {
                    // If even muted playback fails, rotate after short delay
                    adImageTimer = setTimeout(() => {
                        if (isAdPodMode.value && remainingSeconds.value > 1) {
                            playNextInternalAd();
                        }
                    }, 4000);
                });
            });
        });
    }
}

function onInternalAdVideoEnded() {
    if (isAdPodMode.value && remainingSeconds.value > 1) {
        playNextInternalAd();
    }
}

function onInternalAdVideoError() {
    const campaigns = props.publicAdCampaigns || [];
    if (campaigns.length > 1 && isAdPodMode.value && remainingSeconds.value > 1) {
        playNextInternalAd();
    } else {
        adTier.value = 'slate';
        currentAd.value = null;
    }
}

function trackAdImpression(campaignId: number) {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    fetch('/ad/impression', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfMeta?.getAttribute('content') || '',
        },
        body: JSON.stringify({ campaign_id: campaignId }),
    }).catch(() => {
        // Non-blocking impression tracking
    });
}

function cleanupImaOnly() {
    if (vastTimeoutTimer) {
        clearTimeout(vastTimeoutTimer);
        vastTimeoutTimer = null;
    }
    if (imaAdsManager) {
        try {
            imaAdsManager.destroy();
        } catch {
            // Ignore
        }
        imaAdsManager = null;
    }
    if (imaAdsLoader) {
        try {
            imaAdsLoader.destroy();
        } catch {
            // Ignore
        }
        imaAdsLoader = null;
    }
    if (imaAdDisplayContainer) {
        try {
            imaAdDisplayContainer.destroy();
        } catch {
            // Ignore
        }
        imaAdDisplayContainer = null;
    }
    if (imaAdContainerRef.value) {
        imaAdContainerRef.value.innerHTML = '';
    }
}

function cleanupAds() {
    if (adImageTimer) {
        clearTimeout(adImageTimer);
        adImageTimer = null;
    }
    if (adVideoRef.value) {
        adVideoRef.value.pause();
    }
    cleanupImaOnly();
    adTier.value = 'none';
    currentAd.value = null;
}

// ─── Master Clock Countdown & Resync ───
function startMasterClockTimer() {
    stopMasterClockTimer();
    hasRequestedResync = false;

    masterTickTimer = setInterval(() => {
        if (remainingSeconds.value > 0) {
            remainingSeconds.value -= 1;
        }
        if (!isAdPodMode.value) {
            expectedOffsetSeconds.value += 1;
        }

        if (remainingSeconds.value <= 0 && !hasRequestedResync) {
            hasRequestedResync = true;
            emit('request-resync');

            // Safety retry if parent resync hits boundary skew
            if (resyncCooldownTimer) clearTimeout(resyncCooldownTimer);
            resyncCooldownTimer = setTimeout(() => {
                hasRequestedResync = false;
            }, 1500);
        }
    }, 1000);
}

function stopMasterClockTimer() {
    if (masterTickTimer) {
        clearInterval(masterTickTimer);
        masterTickTimer = null;
    }
    if (resyncCooldownTimer) {
        clearTimeout(resyncCooldownTimer);
        resyncCooldownTimer = null;
    }
}

// ─── Controls Visibility & Fullscreen ───
function showControlsTemporarily() {
    controlsVisible.value = true;
    if (controlsHideTimer) clearTimeout(controlsHideTimer);
    controlsHideTimer = setTimeout(() => {
        if (isPlaying.value && !isAdPodMode.value) {
            controlsVisible.value = false;
        }
    }, 3200);
}

function toggleFullscreen() {
    const el = containerRef.value;
    if (!el) return;

    if (!document.fullscreenElement && !(document as any).webkitFullscreenElement) {
        if (el.requestFullscreen) {
            el.requestFullscreen().catch(() => {});
        } else if ((el as any).webkitRequestFullscreen) {
            (el as any).webkitRequestFullscreen();
        }
    } else {
        if (document.exitFullscreen) {
            document.exitFullscreen().catch(() => {});
        } else if ((document as any).webkitExitFullscreen) {
            (document as any).webkitExitFullscreen();
        }
    }
}

function onFullscreenChange() {
    isFullscreen.value = !!(document.fullscreenElement || (document as any).webkitFullscreenElement);
}

// ─── Sync Watchers ───
function initializeLiveState() {
    const block = props.liveState?.current_block;
    remainingSeconds.value = Math.max(0, Math.floor(block?.seconds_remaining ?? 0));
    expectedOffsetSeconds.value = Math.max(0, Math.floor(block?.playback_offset_seconds ?? 0));
    startMasterClockTimer();

    if (block?.mode === 'ad_pod') {
        startCommercialBreak();
    } else {
        setupContentPlayback();
    }
}

watch(
    () => [
        props.channel?.slug,
        props.liveState?.server_time_utc,
        props.liveState?.current_block?.mode,
        props.liveState?.current_block?.playback_offset_seconds,
        activeVideoUrl.value,
    ],
    () => {
        initializeLiveState();
    },
);

onMounted(() => {
    loadAudioPreferences();
    document.addEventListener('fullscreenchange', onFullscreenChange);
    document.addEventListener('webkitfullscreenchange', onFullscreenChange);
    initializeLiveState();
    showControlsTemporarily();
});

onUnmounted(() => {
    stopMasterClockTimer();
    if (controlsHideTimer) clearTimeout(controlsHideTimer);
    if (seekNoticeTimer) clearTimeout(seekNoticeTimer);
    document.removeEventListener('fullscreenchange', onFullscreenChange);
    document.removeEventListener('webkitfullscreenchange', onFullscreenChange);
    destroyHls();
    cleanupAds();
});
</script>

<template>
    <div
        ref="containerRef"
        class="ltv-player-shell"
        :class="{ 'is-fullscreen': isFullscreen, 'controls-hidden': !controlsVisible && isPlaying && !isAdPodMode }"
        @mousemove="showControlsTemporarily"
        @touchstart.passive="showControlsTemporarily"
    >
        <!-- Main Live Broadcast Video -->
        <video
            v-show="!isAdPodMode"
            ref="videoRef"
            class="ltv-video"
            :poster="activeProgramPoster"
            autoplay
            playsinline
            webkit-playsinline
            preload="auto"
            @loadedmetadata="onLoadedMetadata"
            @seeking="onVideoSeeking"
            @ended="onContentVideoEnded"
            @waiting="onVideoWaiting"
            @canplay="onVideoCanPlay"
            @play="onVideoPlay"
            @pause="onVideoPause"
            @error="onVideoError"
        ></video>

        <!-- Empty / Standby Slate when no video source is scheduled -->
        <div v-if="!isAdPodMode && !activeVideoUrl" class="ltv-standby-slate">
            <div class="ltv-slate-glow"></div>
            <img src="/images/logo.png" alt="Impulse Media" class="ltv-slate-logo" />
            <span class="ltv-slate-badge">24/7 BROADCAST</span>
            <h3 class="ltv-slate-title">{{ channel.name }}</h3>
            <p class="ltv-slate-subtitle">
                {{ channel.description || 'Broadcasting curated independent cinema & creator programming around the clock.' }}
            </p>
        </div>

        <!-- Commercial Break Overlay (40/20 Pod) -->
        <div v-if="isAdPodMode" class="ltv-commercial-overlay" role="region" aria-label="Commercial Break">
            <!-- Top Broadcast HUD -->
            <div class="ltv-commercial-hud">
                <div class="ltv-commercial-pill">
                    <span class="ltv-ad-badge">AD BREAK</span>
                    <span class="ltv-pod-text">Commercial Break • Pod #{{ podNumber }}</span>
                </div>
                <div class="ltv-resume-pill">
                    <span class="ltv-resume-dot"></span>
                    Resuming program in <strong>{{ formattedRemaining }}</strong>
                </div>
            </div>

            <!-- Tier 1: Google IMA Container -->
            <div v-show="adTier === 'ima'" ref="imaAdContainerRef" class="ltv-ima-container"></div>

            <!-- Tier 2: Internal AdCampaign Rotation -->
            <div v-if="adTier === 'internal' && currentAd" class="ltv-internal-ad-stage">
                <video
                    v-if="currentAd.media_type === 'video'"
                    ref="adVideoRef"
                    :key="currentAd.media_url"
                    :src="currentAd.media_url"
                    class="ltv-ad-media"
                    autoplay
                    playsinline
                    @ended="onInternalAdVideoEnded"
                    @error="onInternalAdVideoError"
                ></video>
                <img
                    v-else
                    :key="currentAd.media_url"
                    :src="currentAd.media_url"
                    :alt="currentAd.campaign_name || 'Sponsored Advertisement'"
                    class="ltv-ad-media ltv-ad-image-animate"
                />

                <div v-if="currentAd.company_name || currentAd.campaign_name" class="ltv-sponsor-chip">
                    Sponsored by <strong>{{ currentAd.company_name || currentAd.campaign_name }}</strong>
                </div>
            </div>

            <!-- Tier 2 Fallback: Impulse Network Promo Slate -->
            <div v-if="adTier === 'slate' || adTier === 'none'" class="ltv-promo-slate">
                <div class="ltv-promo-bg-grid"></div>
                <div class="ltv-promo-card">
                    <img src="/images/logo.png" alt="Impulse Media" class="ltv-promo-logo" />
                    <div class="ltv-promo-kicker">IMPULSE NETWORK • {{ channel.name.toUpperCase() }}</div>
                    <h3 class="ltv-promo-heading">We'll Be Right Back</h3>
                    <p class="ltv-promo-copy">
                        Discover independent films, series, and creator originals—streaming live 24/7 and on demand.
                    </p>
                    <div class="ltv-promo-countdown">
                        Next segment starts in <span>{{ formattedRemaining }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Broadcast Bug (LIVE Badge + Channel Name) -->
        <div class="ltv-top-hud">
            <div class="ltv-live-pill">
                <span class="ltv-live-dot" aria-hidden="true"></span>
                <span class="ltv-live-word">LIVE</span>
                <span class="ltv-channel-divider">•</span>
                <span class="ltv-channel-label">{{ channel.name }}</span>
            </div>

            <div v-if="channel.theme_genre" class="ltv-genre-pill">
                {{ channel.theme_genre }}
            </div>
        </div>

        <!-- Quick Channel Switcher Pill (optional inside fullscreen or desktop) -->
        <div v-if="channels.length > 1 && isFullscreen" class="ltv-fullscreen-channels">
            <button
                v-for="ch in channels"
                :key="ch.slug"
                type="button"
                class="ltv-fs-ch-btn"
                :class="{ active: ch.slug === channel.slug }"
                @click="emit('channel-switch', ch.slug)"
            >
                {{ ch.name }}
            </button>
        </div>

        <!-- Prominent Glassmorphic "Click to Unmute / Enable Sound" Pill -->
        <Transition name="ltv-fade">
            <button
                v-if="isMuted"
                type="button"
                class="ltv-unmute-pill"
                aria-label="Click to Unmute and Enable Sound"
                @click.stop="enableSoundFromPill"
            >
                <span class="ltv-sound-bars" aria-hidden="true">
                    <span></span>
                    <span></span>
                    <span></span>
                </span>
                <i class="fa-solid fa-volume-xmark"></i>
                <span>Click to Unmute / Enable Sound</span>
            </button>
        </Transition>

        <!-- Forward Seek Lock Notice -->
        <Transition name="ltv-fade">
            <div v-if="seekLockedNotice" class="ltv-seek-notice">
                <i class="fa-solid fa-tower-broadcast"></i>
                <span>Synced to Live Broadcast — Forward seeking disabled</span>
            </div>
        </Transition>

        <!-- Switching / Buffering Loader -->
        <div v-if="isSwitching || isBuffering" class="ltv-loader-overlay">
            <div class="ltv-spinner"></div>
            <span v-if="isSwitching" class="ltv-loader-label">Tuning {{ channel.name }}...</span>
        </div>

        <!-- Stream Error Banner -->
        <div v-if="streamError && !isAdPodMode" class="ltv-error-pill">
            <span>{{ streamError }}</span>
            <button type="button" class="ltv-resync-btn" @click="emit('request-resync')">
                <i class="fa-solid fa-rotate-right"></i> Resync
            </button>
        </div>

        <!-- Bottom Broadcast Control Bar -->
        <div class="ltv-bottom-bar" :class="{ visible: controlsVisible || isMuted || isAdPodMode }">
            <div class="ltv-controls-left">
                <button
                    type="button"
                    class="ltv-ctrl-btn"
                    :title="isMuted ? 'Unmute' : 'Mute'"
                    :aria-label="isMuted ? 'Unmute audio' : 'Mute audio'"
                    @click.stop="toggleMute"
                >
                    <i :class="isMuted ? 'fa-solid fa-volume-xmark' : 'fa-solid fa-volume-high'"></i>
                </button>

                <input
                    type="range"
                    class="ltv-volume-slider"
                    min="0"
                    max="1"
                    step="0.05"
                    :value="isMuted ? 0 : volume"
                    aria-label="Volume"
                    @input.stop="handleVolumeInput"
                />

                <div class="ltv-now-meta">
                    <span class="ltv-now-title">{{ isAdPodMode ? `Ad Break • Pod #${podNumber}` : activeProgramTitle }}</span>
                    <span class="ltv-now-time">Next block in {{ formattedRemaining }}</span>
                </div>
            </div>

            <div class="ltv-controls-right">
                <button
                    type="button"
                    class="ltv-resync-chip"
                    title="Resync to Live Broadcast Clock"
                    @click.stop="emit('request-resync')"
                >
                    <i class="fa-solid fa-tower-broadcast"></i>
                    <span>Sync Live</span>
                </button>

                <button
                    type="button"
                    class="ltv-ctrl-btn"
                    :title="isFullscreen ? 'Exit Fullscreen' : 'Fullscreen'"
                    :aria-label="isFullscreen ? 'Exit Fullscreen' : 'Enter Fullscreen'"
                    @click.stop="toggleFullscreen"
                >
                    <i :class="isFullscreen ? 'fa-solid fa-compress' : 'fa-solid fa-expand'"></i>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ltv-player-shell {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 9;
    background: #07080d;
    border-radius: 18px;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.1);
    box-shadow: 0 24px 70px rgba(0, 0, 0, 0.72), 0 0 0 1px rgba(232, 68, 90, 0.12);
    user-select: none;
}

.ltv-player-shell.is-fullscreen {
    border-radius: 0;
    border: none;
    height: 100vh;
    width: 100vw;
}

.ltv-player-shell.controls-hidden {
    cursor: none;
}

.ltv-video {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
    background: #000;
}

/* Standby Slate */
.ltv-standby-slate {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 2rem;
    background: radial-gradient(circle at 50% 35%, rgba(232, 68, 90, 0.16), #0d0e15 70%);
}

.ltv-slate-logo {
    width: 58px;
    height: 58px;
    object-fit: contain;
    margin-bottom: 1rem;
    filter: drop-shadow(0 6px 18px rgba(232, 68, 90, 0.35));
}

.ltv-slate-badge {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    color: #e8445a;
    background: rgba(232, 68, 90, 0.14);
    border: 1px solid rgba(232, 68, 90, 0.35);
    padding: 0.25rem 0.75rem;
    border-radius: 999px;
    margin-bottom: 0.75rem;
}

.ltv-slate-title {
    margin: 0 0 0.5rem;
    font-size: clamp(1.25rem, 2.5vw, 1.85rem);
    font-weight: 700;
    color: #ffffff;
}

.ltv-slate-subtitle {
    margin: 0;
    max-width: 520px;
    font-size: 0.92rem;
    color: rgba(255, 255, 255, 0.72);
    line-height: 1.55;
}

/* Top HUD */
.ltv-top-hud {
    position: absolute;
    top: 16px;
    left: 16px;
    right: 16px;
    z-index: 20;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    pointer-events: none;
}

.ltv-live-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.4rem 0.85rem;
    border-radius: 999px;
    background: rgba(13, 14, 21, 0.78);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: #fff;
    font-size: 0.8rem;
    font-weight: 600;
}

.ltv-live-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #e8445a;
    box-shadow: 0 0 0 0 rgba(232, 68, 90, 0.8);
    animation: ltv-pulse 1.6s infinite;
}

@keyframes ltv-pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(232, 68, 90, 0.85);
    }
    70% {
        box-shadow: 0 0 0 8px rgba(232, 68, 90, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(232, 68, 90, 0);
    }
}

.ltv-live-word {
    letter-spacing: 0.08em;
    font-weight: 700;
    color: #ff6b81;
}

.ltv-channel-divider {
    opacity: 0.45;
}

.ltv-channel-label {
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ltv-genre-pill {
    padding: 0.35rem 0.75rem;
    border-radius: 999px;
    background: rgba(20, 21, 31, 0.72);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.12);
    color: rgba(255, 255, 255, 0.86);
    font-size: 0.75rem;
    font-weight: 600;
}

/* Fullscreen Channel Switcher */
.ltv-fullscreen-channels {
    position: absolute;
    top: 62px;
    left: 16px;
    z-index: 25;
    display: flex;
    gap: 0.5rem;
}

.ltv-fs-ch-btn {
    background: rgba(13, 14, 21, 0.78);
    color: rgba(255, 255, 255, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 999px;
    padding: 0.3rem 0.75rem;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
}

.ltv-fs-ch-btn.active {
    background: #e8445a;
    border-color: #e8445a;
    color: #fff;
}

/* Glassmorphic Unmute Floating Pill */
.ltv-unmute-pill {
    position: absolute;
    left: 50%;
    bottom: 72px;
    transform: translateX(-50%);
    z-index: 30;
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.72rem 1.35rem;
    border-radius: 999px;
    background: rgba(20, 21, 31, 0.78);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(232, 68, 90, 0.65);
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55), 0 0 24px rgba(232, 68, 90, 0.35);
    color: #ffffff;
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
    white-space: nowrap;
}

.ltv-unmute-pill:hover {
    transform: translateX(-50%) scale(1.04);
    background: rgba(232, 68, 90, 0.92);
    border-color: #ffffff;
    box-shadow: 0 14px 36px rgba(232, 68, 90, 0.5);
}

.ltv-sound-bars {
    display: inline-flex;
    align-items: flex-end;
    gap: 2.5px;
    height: 14px;
}

.ltv-sound-bars span {
    width: 3px;
    border-radius: 2px;
    background: #e8445a;
    animation: ltv-eq 0.9s ease-in-out infinite;
}

.ltv-unmute-pill:hover .ltv-sound-bars span {
    background: #fff;
}

.ltv-sound-bars span:nth-child(1) {
    height: 6px;
    animation-delay: 0s;
}
.ltv-sound-bars span:nth-child(2) {
    height: 13px;
    animation-delay: 0.2s;
}
.ltv-sound-bars span:nth-child(3) {
    height: 9px;
    animation-delay: 0.4s;
}

@keyframes ltv-eq {
    0%, 100% {
        transform: scaleY(0.5);
    }
    50% {
        transform: scaleY(1.15);
    }
}

/* Commercial Break Overlay */
.ltv-commercial-overlay {
    position: absolute;
    inset: 0;
    z-index: 15;
    background: #090a10;
    display: flex;
    align-items: center;
    justify-content: center;
}

.ltv-commercial-hud {
    position: absolute;
    top: 58px;
    left: 16px;
    right: 16px;
    z-index: 22;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    pointer-events: none;
}

.ltv-commercial-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.4rem 0.85rem;
    border-radius: 10px;
    background: rgba(13, 14, 21, 0.86);
    backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: #fff;
    font-size: 0.8rem;
    font-weight: 600;
}

.ltv-ad-badge {
    background: #f5c518;
    color: #0b0c12;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    padding: 0.15rem 0.45rem;
    border-radius: 5px;
}

.ltv-resume-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.4rem 0.85rem;
    border-radius: 10px;
    background: rgba(13, 14, 21, 0.86);
    backdrop-filter: blur(12px);
    border: 1px solid rgba(232, 68, 90, 0.4);
    color: rgba(255, 255, 255, 0.9);
    font-size: 0.8rem;
    font-variant-numeric: tabular-nums;
}

.ltv-resume-pill strong {
    color: #ff7a8d;
}

.ltv-resume-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #22c55e;
}

.ltv-ima-container,
.ltv-internal-ad-stage {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    background: #000;
    display: flex;
    align-items: center;
    justify-content: center;
}

.ltv-ad-media {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.ltv-ad-image-animate {
    animation: ltv-kenburns 10s ease-in-out alternate infinite;
}

@keyframes ltv-kenburns {
    from {
        transform: scale(1);
    }
    to {
        transform: scale(1.04);
    }
}

.ltv-sponsor-chip {
    position: absolute;
    bottom: 68px;
    right: 16px;
    z-index: 22;
    background: rgba(13, 14, 21, 0.82);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: rgba(255, 255, 255, 0.86);
    padding: 0.35rem 0.8rem;
    border-radius: 8px;
    font-size: 0.78rem;
}

/* Promo Slate Fallback */
.ltv-promo-slate {
    position: relative;
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem;
    background: radial-gradient(circle at 50% 45%, rgba(232, 68, 90, 0.2), #0d0e15 72%);
}

.ltv-promo-card {
    position: relative;
    text-align: center;
    max-width: 520px;
    padding: 1.75rem 2rem;
    border-radius: 16px;
    background: rgba(20, 21, 31, 0.78);
    backdrop-filter: blur(14px);
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.ltv-promo-logo {
    width: 48px;
    height: 48px;
    object-fit: contain;
    margin-bottom: 0.75rem;
}

.ltv-promo-kicker {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.12em;
    color: #e8445a;
    margin-bottom: 0.35rem;
}

.ltv-promo-heading {
    margin: 0 0 0.5rem;
    font-size: clamp(1.2rem, 2.4vw, 1.65rem);
    font-weight: 700;
    color: #fff;
}

.ltv-promo-copy {
    margin: 0 0 1rem;
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.74);
    line-height: 1.5;
}

.ltv-promo-countdown {
    display: inline-block;
    padding: 0.4rem 0.95rem;
    border-radius: 999px;
    background: rgba(232, 68, 90, 0.16);
    border: 1px solid rgba(232, 68, 90, 0.4);
    color: #fff;
    font-size: 0.84rem;
    font-variant-numeric: tabular-nums;
}

.ltv-promo-countdown span {
    color: #ff7a8d;
    font-weight: 700;
}

/* Seek Notice & Loaders */
.ltv-seek-notice {
    position: absolute;
    top: 62px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 30;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.45rem 1rem;
    border-radius: 999px;
    background: rgba(13, 14, 21, 0.9);
    border: 1px solid rgba(232, 68, 90, 0.5);
    color: #fff;
    font-size: 0.8rem;
    font-weight: 500;
    white-space: nowrap;
}

.ltv-loader-overlay {
    position: absolute;
    inset: 0;
    z-index: 26;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    background: rgba(13, 14, 21, 0.45);
    pointer-events: none;
}

.ltv-spinner {
    width: 44px;
    height: 44px;
    border: 3.5px solid rgba(255, 255, 255, 0.22);
    border-top-color: #e8445a;
    border-radius: 50%;
    animation: ltv-spin 0.8s linear infinite;
}

@keyframes ltv-spin {
    to {
        transform: rotate(360deg);
    }
}

.ltv-loader-label {
    color: #fff;
    font-size: 0.85rem;
    font-weight: 600;
    background: rgba(13, 14, 21, 0.75);
    padding: 0.3rem 0.85rem;
    border-radius: 999px;
}

.ltv-error-pill {
    position: absolute;
    bottom: 72px;
    left: 16px;
    z-index: 28;
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.45rem 0.9rem;
    border-radius: 10px;
    background: rgba(185, 28, 28, 0.85);
    color: #fff;
    font-size: 0.8rem;
}

.ltv-resync-btn {
    background: rgba(255, 255, 255, 0.2);
    border: none;
    color: #fff;
    border-radius: 6px;
    padding: 0.2rem 0.6rem;
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
}

/* Bottom Controls */
.ltv-bottom-bar {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 24;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 2.25rem 1rem 0.75rem;
    background: linear-gradient(to top, rgba(7, 8, 13, 0.94) 20%, transparent);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.25s ease;
}

.ltv-bottom-bar.visible {
    opacity: 1;
    pointer-events: auto;
}

.ltv-controls-left,
.ltv-controls-right {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
}

.ltv-ctrl-btn {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(20, 21, 31, 0.75);
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background 0.2s, border-color 0.2s;
}

.ltv-ctrl-btn:hover {
    background: #e8445a;
    border-color: #e8445a;
}

.ltv-volume-slider {
    width: 78px;
    accent-color: #e8445a;
    cursor: pointer;
}

.ltv-now-meta {
    display: flex;
    flex-direction: column;
    min-width: 0;
    margin-left: 0.25rem;
}

.ltv-now-title {
    color: #fff;
    font-size: 0.85rem;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ltv-now-time {
    color: rgba(255, 255, 255, 0.65);
    font-size: 0.72rem;
    font-variant-numeric: tabular-nums;
}

.ltv-resync-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    background: rgba(255, 255, 255, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.18);
    color: #fff;
    border-radius: 999px;
    padding: 0.35rem 0.75rem;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s, border-color 0.2s;
}

.ltv-resync-chip:hover {
    background: rgba(232, 68, 90, 0.25);
    border-color: #e8445a;
}

.ltv-fade-enter-active,
.ltv-fade-leave-active {
    transition: opacity 0.25s ease;
}

.ltv-fade-enter-from,
.ltv-fade-leave-to {
    opacity: 0;
}

@media (max-width: 640px) {
    .ltv-player-shell {
        border-radius: 12px;
    }

    .ltv-top-hud {
        top: 10px;
        left: 10px;
        right: 10px;
    }

    .ltv-genre-pill,
    .ltv-volume-slider,
    .ltv-resync-chip span {
        display: none;
    }

    .ltv-unmute-pill {
        bottom: 58px;
        padding: 0.55rem 1rem;
        font-size: 0.8rem;
    }

    .ltv-commercial-hud {
        top: 48px;
        left: 10px;
        right: 10px;
    }

    .ltv-commercial-pill,
    .ltv-resume-pill {
        font-size: 0.72rem;
        padding: 0.3rem 0.65rem;
    }

    .ltv-promo-card {
        padding: 1rem 1.25rem;
    }

    .ltv-promo-copy {
        display: none;
    }
}
</style>
