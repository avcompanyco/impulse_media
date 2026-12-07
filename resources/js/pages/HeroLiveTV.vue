<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import LiveTvPlayer, {
    type LiveChannel,
    type LiveState,
    type PublicAdCampaign,
} from '@/components/LiveTvPlayer.vue';
import AdSenseBanner from '@/components/AdSenseBanner.vue';
import PublicFooter from '@/components/PublicFooter.vue';

export interface FeaturedCatalogItem {
    id: number;
    title?: string;
    name?: string;
    type?: 'movie' | 'serie' | 'series' | 'short' | string;
    content_type?: string;
    description?: string | null;
    synopsis?: string | null;
    genre?: string | null;
    category_name?: string | null;
    poster_url?: string | null;
    vertical_image_url?: string | null;
    horizontal_image_url?: string | null;
    thumbnail_url?: string | null;
    ppv_price?: number | string | null;
    allow_membership?: boolean;
    is_ppv?: boolean;
    watch_url?: string | null;
    creator_name?: string | null;
    release_year?: number | string | null;
}

const props = withDefaults(
    defineProps<{
        channels: LiveChannel[];
        initialChannel: LiveChannel;
        initialLiveState: LiveState;
        featuredCatalog?: FeaturedCatalogItem[];
        publicAdCampaigns?: PublicAdCampaign[];
    }>(),
    {
        featuredCatalog: () => [],
        publicAdCampaigns: () => [],
    },
);

const page = usePage();
const authUser = computed(() => (page.props as any)?.auth?.user || null);
const adsenseConfig = computed(() => (page.props as any)?.adsense || {});

// ─── Active Channel & Live State ───
const activeChannel = ref<LiveChannel>(props.initialChannel || props.channels[0]);
const liveState = ref<LiveState>(props.initialLiveState);
const isSwitching = ref<boolean>(false);
const switchError = ref<string | null>(null);
const mobileMenuOpen = ref<boolean>(false);

// ─── Live 1-Second Clock for EPG Progress ───
const currentTickMs = ref<number>(Date.now());
const blockRemainingSec = ref<number>(
    Math.max(0, Math.floor(props.initialLiveState?.current_block?.seconds_remaining ?? 0)),
);
let epgClockTimer: ReturnType<typeof setInterval> | null = null;

function startEpgClock() {
    if (epgClockTimer) clearInterval(epgClockTimer);
    epgClockTimer = setInterval(() => {
        currentTickMs.value = Date.now();
        if (blockRemainingSec.value > 0) {
            blockRemainingSec.value -= 1;
        }
    }, 1000);
}

// ─── Channel Switching & Master Clock Resync ───
async function fetchChannelLiveState(slug: string, isResync = false) {
    if (!slug) return;
    if (!isResync) {
        isSwitching.value = true;
    }
    switchError.value = null;

    try {
        const response = await fetch(`/api/v1/channels/${encodeURIComponent(slug)}/live-state`, {
            headers: {
                Accept: 'application/json',
            },
        });

        if (!response.ok) {
            throw new Error(`Channel sync failed (${response.status})`);
        }

        const data = await response.json();
        const nextChannel = data.channel || props.channels.find((c) => c.slug === slug) || activeChannel.value;
        const nextLiveState: LiveState = data.live_state || data.liveState || data;

        activeChannel.value = nextChannel;
        liveState.value = nextLiveState;
        blockRemainingSec.value = Math.max(
            0,
            Math.floor(nextLiveState?.current_block?.seconds_remaining ?? 0),
        );
    } catch (err: any) {
        switchError.value = err?.message || 'Unable to synchronize live broadcast.';
    } finally {
        isSwitching.value = false;
    }
}

function handleChannelSelect(channel: LiveChannel) {
    mobileMenuOpen.value = false;
    if (channel.slug === activeChannel.value?.slug && !switchError.value) return;
    activeChannel.value = channel;
    fetchChannelLiveState(channel.slug, false);
}

function handleChannelSwitchSlug(slug: string) {
    const found = props.channels.find((c) => c.slug === slug);
    if (found) {
        handleChannelSelect(found);
    } else {
        fetchChannelLiveState(slug, false);
    }
}

function handlePlayerResync() {
    if (activeChannel.value?.slug) {
        fetchChannelLiveState(activeChannel.value.slug, true);
    }
}

// ─── EPG Formatting & Progress Computations ───
const nowPlaying = computed(() => liveState.value?.now_playing || null);
const currentBlock = computed(() => liveState.value?.current_block || null);
const upNextList = computed(() => (liveState.value?.up_next || []).slice(0, 6));

function formatTimeDisplay(raw?: string | null, fallbackOffsetHours = 0): string {
    if (raw) {
        // If already HH:MM format
        if (/^\d{1,2}:\d{2}(\s?(AM|PM))?$/i.test(raw.trim())) {
            return raw.trim();
        }
        const parsed = new Date(raw);
        if (!Number.isNaN(parsed.getTime())) {
            return parsed.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }
    }
    const d = new Date(currentTickMs.value);
    d.setMinutes(0, 0, 0);
    d.setHours(d.getHours() + fallbackOffsetHours);
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

const slotTimeRange = computed(() => {
    const startRaw =
        currentBlock.value?.slot_start_utc ||
        nowPlaying.value?.start_time_utc ||
        nowPlaying.value?.slot_start;
    const endRaw =
        currentBlock.value?.slot_end_utc ||
        nowPlaying.value?.end_time_utc ||
        nowPlaying.value?.slot_end;

    return `${formatTimeDisplay(startRaw, 0)} - ${formatTimeDisplay(endRaw, 1)}`;
});

const epgProgressPercent = computed(() => {
    const startRaw = currentBlock.value?.slot_start_utc || nowPlaying.value?.start_time_utc;
    const endRaw = currentBlock.value?.slot_end_utc || nowPlaying.value?.end_time_utc;

    if (startRaw && endRaw) {
        const startMs = new Date(startRaw).getTime();
        const endMs = new Date(endRaw).getTime();
        if (!Number.isNaN(startMs) && !Number.isNaN(endMs) && endMs > startMs) {
            const pct = ((currentTickMs.value - startMs) / (endMs - startMs)) * 100;
            return Math.max(0, Math.min(100, pct));
        }
    }

    // Fallback: progress within current broadcast hour (60 minutes)
    const now = new Date(currentTickMs.value);
    const secondsIntoHour = now.getMinutes() * 60 + now.getSeconds();
    return Math.max(0, Math.min(100, (secondsIntoHour / 3600) * 100));
});

const formattedRemainingLabel = computed(() => {
    const s = Math.max(0, blockRemainingSec.value);
    const m = Math.floor(s / 60);
    const sec = s % 60;
    const modeLabel = currentBlock.value?.mode === 'ad_pod' ? 'Ad break ends in' : 'Next break / segment in';
    return `${modeLabel} ${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}`;
});

const nowPlayingCtaUrl = computed(() => {
    const np = nowPlaying.value;
    if (!np) return null;
    if (!authUser.value) {
        return np.watch_url || np.content_id || np.id ? '/register' : null;
    }
    if (np.watch_url) return np.watch_url;
    const id = np.content_id || np.id;
    if (!id) return null;
    const type = (np.type || '').toLowerCase();
    if (type.includes('serie')) return `/serie/${id}`;
    if (type.includes('short')) return `/short/${id}`;
    return `/movie/${id}`;
});

function catalogItemTitle(item: FeaturedCatalogItem): string {
    return item.title || item.name || 'Untitled Feature';
}

function catalogItemPoster(item: FeaturedCatalogItem): string {
    return (
        item.poster_url ||
        item.vertical_image_url ||
        item.horizontal_image_url ||
        item.thumbnail_url ||
        '/images/carrusel1_pc.jpeg'
    );
}

function catalogItemType(item: FeaturedCatalogItem): string {
    const raw = (item.type || item.content_type || 'Movie').toLowerCase();
    if (raw.includes('serie')) return 'Series';
    if (raw.includes('short')) return 'Short';
    return 'Movie';
}

function catalogItemUrl(item: FeaturedCatalogItem): string {
    if (item.watch_url) return item.watch_url;
    if (!authUser.value) return '/register';
    const raw = (item.type || item.content_type || 'movie').toLowerCase();
    if (raw.includes('serie')) return `/serie/${item.id}`;
    return `/movie/${item.id}`;
}

function formatPpvBadge(item: FeaturedCatalogItem): string {
    const price = Number(item.ppv_price || 0);
    if (price > 0) {
        return `PPV $${price.toFixed(2)}`;
    }
    return 'Included in Membership';
}

function channelShortLabel(ch: LiveChannel, idx: number): string {
    return `CH ${ch.channel_number ?? idx + 1}`;
}

onMounted(() => {
    startEpgClock();
});

onUnmounted(() => {
    if (epgClockTimer) clearInterval(epgClockTimer);
});
</script>

<template>
    <Head :title="`Live TV 24/7 — ${activeChannel?.name || 'Impulse Media'}`" />

    <div class="hero-livetv-page">
        <!-- Semantic Header -->
        <header class="site-header">
            <div class="header-inner">
                <div class="header-brand-group">
                    <Link href="/" class="brand-lockup" aria-label="Impulse Media Home">
                        <img src="/images/logo.png" alt="Impulse Media Logo" class="brand-logo" />
                        <div class="brand-text">
                            <span class="brand-name">IMPULSE MEDIA</span>
                            <span class="brand-sub">24/7 LIVE NETWORK</span>
                        </div>
                    </Link>

                    <!-- Header Channel Pills -->
                    <nav class="header-channel-pills" aria-label="Live TV Channels">
                        <button
                            v-for="(ch, idx) in channels"
                            :key="ch.slug"
                            type="button"
                            class="hdr-ch-pill"
                            :class="{ active: ch.slug === activeChannel?.slug }"
                            @click="handleChannelSelect(ch)"
                        >
                            <span class="hdr-live-dot" aria-hidden="true"></span>
                            <span>{{ channelShortLabel(ch, idx) }}</span>
                        </button>
                    </nav>
                </div>

                <!-- Primary Navigation -->
                <nav class="header-nav" aria-label="Main Navigation">
                    <a href="#on-demand-catalog" class="nav-anchor">Catalog</a>
                    <Link href="/shorts" class="nav-anchor">Shorts</Link>
                    <Link href="/about" class="nav-anchor">About</Link>
                    <Link href="/contact" class="nav-anchor">Contact</Link>
                </nav>

                <!-- Auth / Account Actions -->
                <div class="header-actions">
                    <template v-if="authUser">
                        <Link
                            :href="authUser.is_admin ? '/admin' : '/dashboard'"
                            class="btn-header-ghost"
                        >
                            Dashboard
                        </Link>
                        <Link href="/profile" class="btn-header-profile">
                            <img
                                :src="authUser.image_url || '/images/Jhon.webp'"
                                alt="Profile Avatar"
                                class="hdr-avatar"
                            />
                            <span>My Profile</span>
                        </Link>
                    </template>
                    <template v-else>
                        <Link href="/login" class="btn-header-ghost">Log In</Link>
                        <Link href="/register" class="btn-header-primary">Sign Up</Link>
                    </template>

                    <button
                        type="button"
                        class="mobile-menu-btn"
                        :aria-expanded="mobileMenuOpen"
                        aria-label="Toggle Menu"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                    >
                        <i :class="mobileMenuOpen ? 'fa-solid fa-xmark' : 'fa-solid fa-bars'"></i>
                    </button>
                </div>
            </div>

            <!-- Mobile Drawer -->
            <div v-if="mobileMenuOpen" class="mobile-nav-drawer">
                <div class="mobile-channels-row">
                    <button
                        v-for="(ch, idx) in channels"
                        :key="`mob-${ch.slug}`"
                        type="button"
                        class="hdr-ch-pill"
                        :class="{ active: ch.slug === activeChannel?.slug }"
                        @click="handleChannelSelect(ch)"
                    >
                        <span class="hdr-live-dot"></span>
                        <span>{{ channelShortLabel(ch, idx) }} · {{ ch.name }}</span>
                    </button>
                </div>
                <div class="mobile-links-col">
                    <a href="#on-demand-catalog" class="mob-link" @click="mobileMenuOpen = false">Catalog</a>
                    <Link href="/shorts" class="mob-link" @click="mobileMenuOpen = false">Shorts</Link>
                    <Link href="/about" class="mob-link" @click="mobileMenuOpen = false">About</Link>
                    <Link href="/contact" class="mob-link" @click="mobileMenuOpen = false">Contact</Link>
                    <Link href="/pricing" class="mob-link" @click="mobileMenuOpen = false">Membership Plans</Link>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="page-main">
            <!-- Hero Live TV Section -->
            <section class="hero-livetv-section" aria-label="24/7 Live Television Broadcast">
                <div class="cinema-container">
                    <!-- Channel Switcher Bar -->
                    <div class="channel-switcher-bar">
                        <div class="switcher-heading">
                            <span class="broadcast-badge">
                                <span class="pulse-dot"></span>
                                ON AIR NOW
                            </span>
                            <h1 class="hero-title">Impulse 24/7 Live TV</h1>
                        </div>

                        <div class="channel-tabs" role="tablist" aria-label="Select Live Channel">
                            <button
                                v-for="(ch, idx) in channels"
                                :key="`tab-${ch.slug}`"
                                type="button"
                                role="tab"
                                :aria-selected="ch.slug === activeChannel?.slug"
                                class="channel-tab-btn"
                                :class="{ active: ch.slug === activeChannel?.slug }"
                                @click="handleChannelSelect(ch)"
                            >
                                <div class="ch-tab-top">
                                    <span class="ch-num">{{ channelShortLabel(ch, idx) }}</span>
                                    <span v-if="ch.theme_genre" class="ch-genre">{{ ch.theme_genre }}</span>
                                </div>
                                <div class="ch-tab-name">{{ ch.name }}</div>
                            </button>
                        </div>
                    </div>

                    <div v-if="switchError" class="sync-error-banner" role="alert">
                        <span>{{ switchError }}</span>
                        <button type="button" @click="handlePlayerResync">Retry Sync</button>
                    </div>

                    <!-- 16:9 Live TV Cinema Player -->
                    <div class="player-stage-wrapper">
                        <LiveTvPlayer
                            v-if="activeChannel && liveState"
                            :channel="activeChannel"
                            :live-state="liveState"
                            :public-ad-campaigns="publicAdCampaigns"
                            :channels="channels"
                            :is-switching="isSwitching"
                            @request-resync="handlePlayerResync"
                            @channel-switch="handleChannelSwitchSlug"
                        />
                    </div>
                </div>
            </section>

            <!-- Interactive EPG Dock -->
            <section class="epg-dock-section" aria-label="Electronic Program Guide">
                <div class="cinema-container">
                    <div class="epg-grid">
                        <!-- Now Playing Card -->
                        <article class="epg-now-card">
                            <div class="epg-card-header">
                                <div class="epg-badges">
                                    <span class="epg-live-chip">
                                        <span class="pulse-dot"></span>
                                        NOW PLAYING
                                    </span>
                                    <span class="epg-channel-chip">{{ activeChannel?.name }}</span>
                                    <span v-if="nowPlaying?.genre || activeChannel?.theme_genre" class="epg-genre-chip">
                                        {{ nowPlaying?.genre || activeChannel?.theme_genre }}
                                    </span>
                                </div>
                                <span class="epg-slot-window">{{ slotTimeRange }}</span>
                            </div>

                            <h2 class="epg-program-title">
                                {{ nowPlaying?.title || `${activeChannel?.name} Continuous Broadcast` }}
                            </h2>

                            <p class="epg-program-synopsis">
                                {{
                                    nowPlaying?.description ||
                                    nowPlaying?.synopsis ||
                                    activeChannel?.description ||
                                    'Enjoy curated independent cinema, original series episodes, and creator showcases broadcast continuously in our signature 40/20 live format.'
                                }}
                            </p>

                            <!-- Live Hour Progress -->
                            <div class="epg-progress-block">
                                <div class="epg-progress-meta">
                                    <span>{{ slotTimeRange }}</span>
                                    <span class="epg-countdown-text">{{ formattedRemainingLabel }}</span>
                                </div>
                                <div
                                    class="epg-progress-track"
                                    role="progressbar"
                                    :aria-valuenow="Math.round(epgProgressPercent)"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                >
                                    <div
                                        class="epg-progress-fill"
                                        :style="{ width: `${epgProgressPercent}%` }"
                                    ></div>
                                </div>
                            </div>

                            <div class="epg-actions-row">
                                <span class="format-pill">
                                    <i class="fa-solid fa-clapperboard"></i>
                                    40m Content • 20m Commercials
                                </span>

                                <Link
                                    v-if="nowPlayingCtaUrl"
                                    :href="nowPlayingCtaUrl"
                                    class="epg-ondemand-cta"
                                >
                                    <i class="fa-solid fa-play"></i>
                                    {{
                                        nowPlaying?.ppv_price && Number(nowPlaying.ppv_price) > 0
                                            ? `Watch On-Demand / Buy PPV ($${Number(nowPlaying.ppv_price).toFixed(2)})`
                                            : 'Watch On-Demand'
                                    }}
                                </Link>
                            </div>
                        </article>

                        <!-- Up Next 6-Hour Timeline -->
                        <div class="epg-upnext-panel">
                            <div class="epg-upnext-header">
                                <h3>Up Next on {{ activeChannel?.name }}</h3>
                                <span class="epg-schedule-sub">24-Hour Linear Schedule</span>
                            </div>

                            <div v-if="upNextList.length > 0" class="upnext-scroll-row">
                                <article
                                    v-for="(item, idx) in upNextList"
                                    :key="`upnext-${idx}-${item.title}`"
                                    class="upnext-card"
                                >
                                    <div class="upnext-thumb-wrap">
                                        <img
                                            :src="item.thumbnail_url || item.poster_url || '/images/carrusel1_pc.jpeg'"
                                            :alt="item.title"
                                            class="upnext-thumb"
                                            loading="lazy"
                                        />
                                        <span class="upnext-time-badge">
                                            {{ formatTimeDisplay(item.start_time_utc || item.slot_start, idx + 1) }}
                                            -
                                            {{ formatTimeDisplay(item.end_time_utc || item.slot_end, idx + 2) }}
                                        </span>
                                    </div>
                                    <div class="upnext-body">
                                        <div class="upnext-meta-badges">
                                            <span class="upnext-format-badge">40m Content / 20m Ads</span>
                                            <span v-if="item.genre || item.type" class="upnext-type-badge">
                                                {{ item.genre || item.type }}
                                            </span>
                                        </div>
                                        <h4 class="upnext-title">{{ item.title }}</h4>
                                        <p v-if="item.description" class="upnext-desc">{{ item.description }}</p>
                                    </div>
                                </article>
                            </div>

                            <div v-else class="upnext-empty">
                                <i class="fa-solid fa-calendar-days"></i>
                                <p>Continuous 24-hour programming lineup queued for {{ activeChannel?.name }}.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- AdSense Display Slot 1 (Below EPG Dock, Never Overlapping Player) -->
            <section class="adsense-section" aria-label="Sponsored Display">
                <div class="cinema-container">
                    <AdSenseBanner
                        :slot-id="adsenseConfig.slot_hero_banner"
                        format="horizontal"
                        label="Advertisement"
                    />
                </div>
            </section>

            <!-- Browse On-Demand Catalog Showcase -->
            <section id="on-demand-catalog" class="catalog-section" aria-label="On-Demand Streaming Catalog">
                <div class="cinema-container">
                    <div class="section-header-bar">
                        <div>
                            <span class="section-kicker">STREAM ON DEMAND</span>
                            <h2 class="section-heading">Featured Movies &amp; Original Series</h2>
                            <p class="section-lead">
                                Watch instantly on demand with an Impulse Membership or unlock individual Pay-Per-View premieres directly from independent creators.
                            </p>
                        </div>

                        <Link
                            :href="authUser ? '/dashboard' : '/register'"
                            class="explore-catalog-btn"
                        >
                            <span>Explore Full On-Demand Catalog</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </Link>
                    </div>

                    <div v-if="featuredCatalog.length > 0" class="catalog-grid">
                        <article
                            v-for="item in featuredCatalog"
                            :key="`cat-${item.id}-${catalogItemTitle(item)}`"
                            class="catalog-card"
                        >
                            <Link :href="catalogItemUrl(item)" class="catalog-card-link">
                                <div class="catalog-poster-wrap">
                                    <img
                                        :src="catalogItemPoster(item)"
                                        :alt="catalogItemTitle(item)"
                                        class="catalog-poster"
                                        loading="lazy"
                                    />
                                    <span class="catalog-type-pill">{{ catalogItemType(item) }}</span>
                                    <span
                                        class="catalog-pricing-pill"
                                        :class="{ ppv: Number(item.ppv_price || 0) > 0 }"
                                    >
                                        {{ formatPpvBadge(item) }}
                                    </span>
                                </div>

                                <div class="catalog-card-body">
                                    <div class="catalog-meta-line">
                                        <span class="catalog-genre">{{ item.genre || item.category_name || 'Independent Cinema' }}</span>
                                        <span v-if="item.release_year" class="catalog-year">{{ item.release_year }}</span>
                                    </div>
                                    <h3 class="catalog-title">{{ catalogItemTitle(item) }}</h3>
                                    <p class="catalog-description">
                                        {{
                                            item.description ||
                                            item.synopsis ||
                                            'Stream this exclusive independent production on Impulse Media—available on demand for members and pay-per-view audiences.'
                                        }}
                                    </p>
                                    <div class="catalog-card-footer">
                                        <span v-if="item.creator_name" class="catalog-creator">
                                            By {{ item.creator_name }}
                                        </span>
                                        <span class="catalog-watch-cta">
                                            Watch Now <i class="fa-solid fa-chevron-right"></i>
                                        </span>
                                    </div>
                                </div>
                            </Link>
                        </article>
                    </div>

                    <div v-else class="catalog-empty-card">
                        <h3>Curated Independent Cinema &amp; Series</h3>
                        <p>
                            Join Impulse Media to unlock full-length feature films, episodic series, and creator originals anytime on desktop or mobile.
                        </p>
                        <Link href="/register" class="explore-catalog-btn">
                            Create Free Account
                        </Link>
                    </div>
                </div>
            </section>

            <!-- AdSense Display Slot 2 -->
            <section class="adsense-section" aria-label="Sponsored Display">
                <div class="cinema-container">
                    <AdSenseBanner
                        :slot-id="adsenseConfig.slot_catalog_banner"
                        format="auto"
                        label="Advertisement"
                    />
                </div>
            </section>

            <!-- Editorial Network Overview Section -->
            <section class="network-overview-section" aria-label="About the Impulse Media Network">
                <div class="cinema-container">
                    <div class="overview-intro">
                        <span class="section-kicker">THE IMPULSE NETWORK</span>
                        <h2 class="section-heading">Always-On Live Television Meets Creator-First Streaming</h2>
                        <p class="section-lead">
                            Impulse Media bridges the immediacy of classic broadcast television with modern on-demand freedom—bringing independent cinema, genre showcases, and emerging filmmakers to a global audience.
                        </p>
                    </div>

                    <div class="overview-cards-grid">
                        <article class="overview-card">
                            <div class="overview-icon">
                                <i class="fa-solid fa-tower-broadcast"></i>
                            </div>
                            <h3>3 Curated 24/7 Linear Channels</h3>
                            <p>
                                Tune in anytime to our three always-on channels—Action &amp; Sci-Fi, Drama &amp; Indie Cinema, and Docs &amp; Creator Shorts. Every hour follows a clean 40/20 broadcast rhythm with synchronized playback across every viewer screen.
                            </p>
                        </article>

                        <article class="overview-card">
                            <div class="overview-icon">
                                <i class="fa-solid fa-film"></i>
                            </div>
                            <h3>Independent Creator Ecosystem</h3>
                            <p>
                                We empower independent filmmakers, showrunners, and digital storytellers with transparent revenue sharing, direct Pay-Per-View premieres, and dedicated creator channels where audiences can follow their favorite voices.
                            </p>
                        </article>

                        <article class="overview-card">
                            <div class="overview-icon">
                                <i class="fa-solid fa-crown"></i>
                            </div>
                            <h3>Flexible Viewing for Every Audience</h3>
                            <p>
                                Watch our 24/7 Live TV broadcast channels and public Shorts completely free with commercial support, upgrade to an Impulse Membership for unlimited on-demand streaming and member discounts, or unlock exclusive PPV releases.
                            </p>
                        </article>
                    </div>
                </div>
            </section>
        </main>

        <!-- Semantic Footer -->
        <PublicFooter />
    </div>
</template>

<style scoped>
.hero-livetv-page {
    min-height: 100vh;
    max-width: 100%;
    overflow-x: hidden;
    display: flex;
    flex-direction: column;
    background-color: #0d0e15;
    color: #f4f6fb;
    font-family: 'Poppins', system-ui, -apple-system, sans-serif;
}

.cinema-container {
    width: 100%;
    max-width: 1380px;
    min-width: 0;
    margin: 0 auto;
    padding: 0 1.25rem;
    box-sizing: border-box;
}

/* ─── Header ─── */
.site-header {
    position: sticky;
    top: 0;
    z-index: 400;
    background: rgba(13, 14, 21, 0.88);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}

.header-inner {
    max-width: 1380px;
    margin: 0 auto;
    padding: 0.75rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.header-brand-group {
    display: flex;
    align-items: center;
    gap: 1.25rem;
    min-width: 0;
}

.brand-lockup {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    text-decoration: none;
    color: #fff;
    flex-shrink: 0;
}

.brand-logo {
    width: 38px;
    height: 38px;
    object-fit: contain;
}

.brand-text {
    display: flex;
    flex-direction: column;
    line-height: 1.1;
}

.brand-name {
    font-size: 0.95rem;
    font-weight: 700;
    letter-spacing: 0.06em;
}

.brand-sub {
    font-size: 0.62rem;
    font-weight: 600;
    letter-spacing: 0.14em;
    color: #e8445a;
}

.header-channel-pills {
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.hdr-ch-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.32rem 0.75rem;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.04);
    color: rgba(255, 255, 255, 0.8);
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
}

.hdr-ch-pill:hover {
    border-color: rgba(232, 68, 90, 0.55);
    color: #fff;
}

.hdr-ch-pill.active {
    background: #e8445a;
    border-color: #e8445a;
    color: #fff;
    box-shadow: 0 4px 16px rgba(232, 68, 90, 0.35);
}

.hdr-live-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.hdr-ch-pill:not(.active) .hdr-live-dot {
    background: #e8445a;
}

.header-nav {
    display: flex;
    align-items: center;
    gap: 1.35rem;
}

.nav-anchor {
    color: rgba(255, 255, 255, 0.78);
    text-decoration: none;
    font-size: 0.88rem;
    font-weight: 500;
    transition: color 0.2s;
}

.nav-anchor:hover {
    color: #e8445a;
}

.header-actions {
    display: flex;
    align-items: center;
    gap: 0.65rem;
}

.btn-header-ghost {
    padding: 0.42rem 1rem;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.25);
    color: #fff;
    text-decoration: none;
    font-size: 0.84rem;
    font-weight: 500;
    transition: background 0.2s, border-color 0.2s;
    white-space: nowrap;
}

.btn-header-ghost:hover {
    background: rgba(255, 255, 255, 0.1);
    color: #fff;
}

.btn-header-primary {
    padding: 0.45rem 1.15rem;
    border-radius: 999px;
    background: #e8445a;
    color: #fff;
    text-decoration: none;
    font-size: 0.84rem;
    font-weight: 600;
    transition: background 0.2s, transform 0.2s;
    white-space: nowrap;
}

.btn-header-primary:hover {
    background: #d1354a;
    color: #fff;
    transform: translateY(-1px);
}

.btn-header-profile {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.25rem 0.9rem 0.25rem 0.3rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.2);
    color: #fff;
    text-decoration: none;
    font-size: 0.84rem;
    font-weight: 500;
}

.hdr-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
}

.mobile-menu-btn {
    display: none;
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.15);
    color: #fff;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.mobile-nav-drawer {
    padding: 1rem 1.25rem 1.25rem;
    background: #14151f;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.mobile-channels-row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.mobile-links-col {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.mob-link {
    color: rgba(255, 255, 255, 0.85);
    text-decoration: none;
    font-size: 0.92rem;
    font-weight: 500;
    padding: 0.4rem 0;
}

/* ─── Hero Live TV Section ─── */
.page-main {
    flex: 1;
}

.hero-livetv-section {
    padding: 1.5rem 0 1.25rem;
    background: radial-gradient(ellipse at top, rgba(232, 68, 90, 0.14), transparent 55%);
}

.channel-switcher-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}

.switcher-heading {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.broadcast-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.12em;
    color: #ff7a8d;
    text-transform: uppercase;
}

.pulse-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #e8445a;
    display: inline-block;
    animation: hero-pulse 1.5s infinite;
}

@keyframes hero-pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(232, 68, 90, 0.85);
    }
    70% {
        box-shadow: 0 0 0 7px rgba(232, 68, 90, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(232, 68, 90, 0);
    }
}

.hero-title {
    margin: 0;
    font-size: clamp(1.35rem, 2.3vw, 1.9rem);
    font-weight: 700;
    letter-spacing: -0.02em;
    color: #fff;
}

.channel-tabs {
    display: grid;
    grid-template-columns: repeat(3, minmax(150px, 1fr));
    gap: 0.65rem;
    flex: 1;
    max-width: 680px;
}

.channel-tab-btn {
    text-align: left;
    padding: 0.65rem 0.9rem;
    border-radius: 12px;
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.1);
    color: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
}

.channel-tab-btn:hover {
    border-color: rgba(232, 68, 90, 0.5);
    background: #1a1c29;
}

.channel-tab-btn.active {
    background: linear-gradient(135deg, rgba(232, 68, 90, 0.22), #191a28);
    border-color: #e8445a;
    box-shadow: 0 8px 24px rgba(232, 68, 90, 0.2);
}

.ch-tab-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem;
    margin-bottom: 0.2rem;
}

.ch-num {
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    color: #e8445a;
}

.ch-genre {
    font-size: 0.66rem;
    color: rgba(255, 255, 255, 0.6);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.ch-tab-name {
    font-size: 0.86rem;
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sync-error-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.65rem 1rem;
    margin-bottom: 0.85rem;
    border-radius: 10px;
    background: rgba(232, 68, 90, 0.14);
    border: 1px solid rgba(232, 68, 90, 0.4);
    color: #ffd5dc;
    font-size: 0.85rem;
}

.sync-error-banner button {
    background: #e8445a;
    border: none;
    color: #fff;
    padding: 0.3rem 0.75rem;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
}

.player-stage-wrapper {
    width: 100%;
}

/* ─── EPG Dock ─── */
.epg-dock-section {
    padding: 0.75rem 0 1.75rem;
}

.epg-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 1.25fr);
    gap: 1.25rem;
}

.epg-now-card,
.epg-upnext-panel {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px;
    padding: 1.25rem 1.35rem;
    min-width: 0;
    max-width: 100%;
    overflow: hidden;
    box-sizing: border-box;
}

.epg-card-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.75rem;
}

.epg-badges {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.epg-live-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    background: rgba(232, 68, 90, 0.16);
    border: 1px solid rgba(232, 68, 90, 0.4);
    color: #ff7a8d;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.06em;
}

.epg-channel-chip,
.epg-genre-chip {
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.06);
    color: rgba(255, 255, 255, 0.85);
    font-size: 0.72rem;
    font-weight: 600;
}

.epg-slot-window {
    font-size: 0.78rem;
    color: rgba(255, 255, 255, 0.65);
    font-variant-numeric: tabular-nums;
}

.epg-program-title {
    margin: 0 0 0.45rem;
    font-size: 1.28rem;
    font-weight: 700;
    color: #fff;
}

.epg-program-synopsis {
    margin: 0 0 1rem;
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.72);
    line-height: 1.55;
}

.epg-progress-block {
    margin-bottom: 1rem;
}

.epg-progress-meta {
    display: flex;
    justify-content: space-between;
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.65);
    margin-bottom: 0.4rem;
    font-variant-numeric: tabular-nums;
}

.epg-countdown-text {
    color: #ff8a9b;
    font-weight: 600;
}

.epg-progress-track {
    height: 7px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.09);
    overflow: hidden;
}

.epg-progress-fill {
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, #e8445a, #ff7a8d);
    transition: width 0.8s linear;
}

.epg-actions-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.format-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.76rem;
    color: rgba(255, 255, 255, 0.68);
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.08);
    padding: 0.35rem 0.75rem;
    border-radius: 8px;
}

.epg-ondemand-cta {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.42rem 0.9rem;
    border-radius: 8px;
    background: rgba(232, 68, 90, 0.14);
    border: 1px solid rgba(232, 68, 90, 0.45);
    color: #ff8a9b;
    text-decoration: none;
    font-size: 0.78rem;
    font-weight: 600;
    transition: all 0.2s ease;
}

.epg-ondemand-cta:hover {
    background: #e8445a;
    color: #fff;
}

/* Up Next */
.epg-upnext-panel {
    display: flex;
    flex-direction: column;
}

.epg-upnext-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 0.9rem;
}

.epg-upnext-header h3 {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: #fff;
}

.epg-schedule-sub {
    font-size: 0.74rem;
    color: rgba(255, 255, 255, 0.55);
}

.upnext-scroll-row {
    display: flex;
    gap: 0.85rem;
    overflow-x: auto;
    padding-bottom: 0.45rem;
    scroll-snap-type: x mandatory;
}

.upnext-scroll-row::-webkit-scrollbar {
    height: 6px;
}

.upnext-scroll-row::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.16);
    border-radius: 999px;
}

.upnext-card {
    flex: 0 0 220px;
    scroll-snap-align: start;
    border-radius: 12px;
    overflow: hidden;
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    flex-direction: column;
}

.upnext-thumb-wrap {
    position: relative;
    aspect-ratio: 16 / 9;
    background: #090a10;
}

.upnext-thumb {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.upnext-time-badge {
    position: absolute;
    left: 8px;
    bottom: 8px;
    padding: 0.2rem 0.5rem;
    border-radius: 6px;
    background: rgba(13, 14, 21, 0.86);
    color: #fff;
    font-size: 0.68rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.upnext-body {
    padding: 0.75rem;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.upnext-meta-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.upnext-format-badge {
    font-size: 0.64rem;
    font-weight: 600;
    color: #4ade80;
    background: rgba(74, 222, 128, 0.12);
    padding: 0.14rem 0.45rem;
    border-radius: 4px;
}

.upnext-type-badge {
    font-size: 0.64rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.75);
    background: rgba(255, 255, 255, 0.08);
    padding: 0.14rem 0.45rem;
    border-radius: 4px;
}

.upnext-title {
    margin: 0;
    font-size: 0.86rem;
    font-weight: 600;
    color: #fff;
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.upnext-desc {
    margin: 0;
    font-size: 0.74rem;
    color: rgba(255, 255, 255, 0.6);
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.upnext-empty {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 2rem;
    color: rgba(255, 255, 255, 0.55);
    text-align: center;
    font-size: 0.88rem;
}

/* ─── AdSense Sections ─── */
.adsense-section {
    padding: 1.25rem 0 2rem;
    position: relative;
    z-index: 1;
    overflow: hidden;
}

/* ─── Catalog Showcase ─── */
.catalog-section {
    padding: 2.25rem 0 2rem;
}

.section-header-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1.25rem;
    margin-bottom: 1.75rem;
}

.section-kicker {
    display: inline-block;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.14em;
    color: #e8445a;
    margin-bottom: 0.35rem;
}

.section-heading {
    margin: 0 0 0.45rem;
    font-size: clamp(1.35rem, 2.2vw, 1.85rem);
    font-weight: 700;
    color: #fff;
}

.section-lead {
    margin: 0;
    max-width: 680px;
    font-size: 0.92rem;
    color: rgba(255, 255, 255, 0.7);
    line-height: 1.6;
}

.explore-catalog-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.75rem 1.4rem;
    border-radius: 999px;
    background: #e8445a;
    color: #fff;
    text-decoration: none;
    font-size: 0.88rem;
    font-weight: 600;
    transition: background 0.2s, transform 0.2s;
    white-space: nowrap;
}

.explore-catalog-btn:hover {
    background: #d1354a;
    color: #fff;
    transform: translateY(-2px);
}

.catalog-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 1.25rem;
}

.catalog-card {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px;
    overflow: hidden;
    transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
}

.catalog-card:hover {
    transform: translateY(-4px);
    border-color: rgba(232, 68, 90, 0.45);
    box-shadow: 0 16px 36px rgba(0, 0, 0, 0.45);
}

.catalog-card-link {
    display: flex;
    flex-direction: column;
    height: 100%;
    text-decoration: none;
    color: inherit;
}

.catalog-poster-wrap {
    position: relative;
    aspect-ratio: 16 / 10;
    background: #090a10;
    overflow: hidden;
}

.catalog-poster {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.35s ease;
}

.catalog-card:hover .catalog-poster {
    transform: scale(1.04);
}

.catalog-type-pill {
    position: absolute;
    top: 10px;
    left: 10px;
    padding: 0.2rem 0.55rem;
    border-radius: 6px;
    background: rgba(13, 14, 21, 0.84);
    backdrop-filter: blur(8px);
    color: #fff;
    font-size: 0.68rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.catalog-pricing-pill {
    position: absolute;
    top: 10px;
    right: 10px;
    padding: 0.22rem 0.6rem;
    border-radius: 6px;
    background: rgba(34, 197, 94, 0.9);
    color: #062110;
    font-size: 0.68rem;
    font-weight: 700;
}

.catalog-pricing-pill.ppv {
    background: #e8445a;
    color: #fff;
}

.catalog-card-body {
    padding: 1rem 1.1rem 1.15rem;
    display: flex;
    flex-direction: column;
    flex: 1;
}

.catalog-meta-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.72rem;
    color: rgba(255, 255, 255, 0.55);
    margin-bottom: 0.35rem;
}

.catalog-genre {
    color: #ff8a9b;
    font-weight: 600;
}

.catalog-title {
    margin: 0 0 0.45rem;
    font-size: 1.02rem;
    font-weight: 700;
    color: #fff;
}

.catalog-description {
    margin: 0 0 0.9rem;
    font-size: 0.82rem;
    color: rgba(255, 255, 255, 0.68);
    line-height: 1.5;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
    flex: 1;
}

.catalog-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-top: 0.65rem;
    border-top: 1px solid rgba(255, 255, 255, 0.07);
    font-size: 0.76rem;
}

.catalog-creator {
    color: rgba(255, 255, 255, 0.6);
}

.catalog-watch-cta {
    color: #e8445a;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}

.catalog-empty-card {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px;
    padding: 2.5rem 1.5rem;
    text-align: center;
}

/* ─── Editorial Network Overview ─── */
.network-overview-section {
    padding: 2.25rem 0 3.5rem;
}

.overview-intro {
    margin-bottom: 1.75rem;
}

.overview-cards-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1.25rem;
}

.overview-card {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px;
    padding: 1.5rem;
}

.overview-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(232, 68, 90, 0.14);
    border: 1px solid rgba(232, 68, 90, 0.35);
    color: #e8445a;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    margin-bottom: 1rem;
}

.overview-card h3 {
    margin: 0 0 0.55rem;
    font-size: 1.05rem;
    font-weight: 700;
    color: #fff;
}

.overview-card p {
    margin: 0;
    font-size: 0.86rem;
    color: rgba(255, 255, 255, 0.7);
    line-height: 1.6;
}

/* ─── Responsive ─── */
@media (max-width: 1024px) {
    .header-channel-pills,
    .header-nav {
        display: none;
    }

    .mobile-menu-btn {
        display: inline-flex;
    }

    .epg-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .overview-cards-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .channel-tabs {
        grid-template-columns: minmax(0, 1fr);
        max-width: 100%;
        width: 100%;
    }

    .epg-now-card,
    .epg-upnext-panel {
        padding: 1rem;
    }

    .btn-header-ghost {
        display: none;
    }
}
</style>
