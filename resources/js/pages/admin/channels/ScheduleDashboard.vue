<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AdminDashboardLayout from '@/layouts/AdminDashboardLayout.vue';

export interface AdminChannel {
    id: number;
    name: string;
    slug: string;
    channel_number?: number;
    description?: string | null;
    theme_genre?: string | null;
    vast_tag_url?: string | null;
    is_active: boolean;
}

export interface CatalogMediaItem {
    id: number;
    content_id?: number;
    chapter_id?: number | null;
    program_type?: string;
    title: string;
    type: 'movie' | 'episode' | 'chapter' | 'short' | 'serie' | string;
    genre?: string | null;
    duration_seconds?: number | null;
    duration_formatted?: string | null;
    thumbnail_url?: string | null;
    series_title?: string | null;
    season_number?: number | null;
    episode_number?: number | null;
}

export interface ScheduleSlot {
    id: number;
    channel_id?: number;
    schedule_date?: string;
    hour_slot: number;
    content_id?: number | null;
    content_type?: string | null;
    title?: string | null;
    content_title?: string | null;
    thumbnail_url?: string | null;
    duration_seconds?: number | null;
    start_offset_seconds?: number | null;
    offset_seconds?: number | null;
    content?: {
        id?: number;
        title?: string;
        type?: string;
        thumbnail_url?: string | null;
        duration_seconds?: number | null;
    } | null;
}

const props = withDefaults(
    defineProps<{
        channels: AdminChannel[];
        selectedChannelId: number;
        selectedDate: string;
        schedules?: ScheduleSlot[];
        catalogItems?: CatalogMediaItem[];
    }>(),
    {
        schedules: () => [],
        catalogItems: () => [],
    },
);

// ─── Active Selection & Navigation ───
const currentChannelId = ref<number>(props.selectedChannelId || props.channels[0]?.id || 1);
const currentDate = ref<string>(props.selectedDate || new Date().toISOString().slice(0, 10));

watch(
    () => props.selectedChannelId,
    (val) => {
        if (val) currentChannelId.value = val;
    },
);

watch(
    () => props.selectedDate,
    (val) => {
        if (val) currentDate.value = val;
    },
);

const activeChannel = computed<AdminChannel | undefined>(() => {
    return props.channels.find((c) => c.id === currentChannelId.value) || props.channels[0];
});

function navigateSchedule(channelId: number, dateStr: string) {
    currentChannelId.value = channelId;
    currentDate.value = dateStr;
    router.get(
        '/admin/channels/schedule',
        { channel_id: channelId, date: dateStr },
        { preserveState: true, preserveScroll: true },
    );
}

function handleChannelTabClick(channelId: number) {
    if (channelId === currentChannelId.value) return;
    navigateSchedule(channelId, currentDate.value);
}

function handleDateChange(event: Event) {
    const target = event.target as HTMLInputElement;
    if (!target.value) return;
    navigateSchedule(currentChannelId.value, target.value);
}

// ─── Catalog Drawer Search & Filtering ───
const searchQuery = ref<string>('');
const typeFilter = ref<'all' | 'movie' | 'episode' | 'short'>('all');

function normalizeCatalogType(raw?: string | null): 'movie' | 'episode' | 'short' {
    const t = (raw || '').toLowerCase();
    if (t.includes('short')) return 'short';
    if (t.includes('episode') || t.includes('chapter') || t.includes('serie')) return 'episode';
    return 'movie';
}

const filteredCatalog = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return props.catalogItems.filter((item) => {
        const normType = normalizeCatalogType(item.type);
        if (typeFilter.value !== 'all' && normType !== typeFilter.value) {
            return false;
        }
        if (!q) return true;
        return (
            item.title.toLowerCase().includes(q) ||
            (item.genre || '').toLowerCase().includes(q) ||
            (item.series_title || '').toLowerCase().includes(q)
        );
    });
});

// ─── 24-Hour Timeline Mapping (00:00 - 23:00) ───
const hours = Array.from({ length: 24 }, (_, i) => i);

const scheduleByHour = computed<Record<number, ScheduleSlot | undefined>>(() => {
    const map: Record<number, ScheduleSlot | undefined> = {};
    for (const slot of props.schedules) {
        if (typeof slot.hour_slot === 'number') {
            map[slot.hour_slot] = slot;
        }
    }
    return map;
});

const filledHoursCount = computed(() => {
    return hours.filter((h) => Boolean(scheduleByHour.value[h])).length;
});

function formatHourRange(hour: number): string {
    const start = `${String(hour).padStart(2, '0')}:00`;
    const endHour = (hour + 1) % 24;
    const end = `${String(endHour).padStart(2, '0')}:00`;
    return `${start} - ${end}`;
}

function formatOffsetLabel(slot: ScheduleSlot): string {
    const sec = slot.start_offset_seconds ?? slot.offset_seconds ?? 0;
    const mins = Math.floor(sec / 60);
    const rem = sec % 60;
    return `+${String(mins).padStart(2, '0')}:${String(rem).padStart(2, '0')}`;
}

function formatDuration(seconds?: number | null, fallback?: string | null): string {
    if (fallback) return fallback;
    if (!seconds || seconds <= 0) return '—';
    const hrs = Math.floor(seconds / 3600);
    const mins = Math.floor((seconds % 3600) / 60);
    if (hrs > 0) return `${hrs}h ${mins}m`;
    return `${mins}m`;
}

function slotTitle(slot: ScheduleSlot): string {
    return slot.title || slot.content_title || slot.content?.title || 'Scheduled Broadcast';
}

function slotType(slot: ScheduleSlot): string {
    return slot.content_type || slot.content?.type || 'Program';
}

function slotThumb(slot: ScheduleSlot): string {
    return slot.thumbnail_url || slot.content?.thumbnail_url || '/images/carrusel1_pc.jpeg';
}

// 40/20 Breakdown Segments: 4 × 10m Content (Blue) interleaved with 4 × 5m Ad Pods (Green)
const broadcastSegments = [
    { kind: 'content', label: 'Block 1 (10m)', duration: 10, range: '00–10m' },
    { kind: 'ad', label: 'Pod #1 (5m)', duration: 5, range: '10–15m' },
    { kind: 'content', label: 'Block 2 (10m)', duration: 10, range: '15–25m' },
    { kind: 'ad', label: 'Pod #2 (5m)', duration: 5, range: '25–30m' },
    { kind: 'content', label: 'Block 3 (10m)', duration: 10, range: '30–40m' },
    { kind: 'ad', label: 'Pod #3 (5m)', duration: 5, range: '40–45m' },
    { kind: 'content', label: 'Block 4 (10m)', duration: 10, range: '45–55m' },
    { kind: 'ad', label: 'Pod #4 (5m)', duration: 5, range: '55–60m' },
] as const;

// ─── Drag & Drop + Slot Assignment ───
const draggedItem = ref<CatalogMediaItem | null>(null);
const dragOverHour = ref<number | null>(null);
const assigningHour = ref<number | null>(null);
const deletingSlotId = ref<number | null>(null);

function onDragStart(event: DragEvent, item: CatalogMediaItem) {
    draggedItem.value = item;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'copy';
        event.dataTransfer.setData('application/json', JSON.stringify(item));
    }
}

function onDragEnd() {
    draggedItem.value = null;
    dragOverHour.value = null;
}

function onDragOver(hour: number) {
    dragOverHour.value = hour;
}

function onDragLeave(hour: number) {
    if (dragOverHour.value === hour) {
        dragOverHour.value = null;
    }
}

function onDrop(event: DragEvent, hour: number) {
    dragOverHour.value = null;
    let item = draggedItem.value;
    if (!item && event.dataTransfer) {
        try {
            const raw = event.dataTransfer.getData('application/json');
            if (raw) item = JSON.parse(raw);
        } catch {
            // Ignore invalid JSON drop
        }
    }
    draggedItem.value = null;
    if (!item) return;

    assignItemToHour(item, hour, 0);
}

function assignItemToHour(item: CatalogMediaItem, hour: number, offsetSeconds = 0) {
    if (!activeChannel.value) return;
    assigningHour.value = hour;

    router.post(
        '/admin/channels/schedule/slot',
        {
            channel_id: activeChannel.value.id,
            schedule_date: currentDate.value,
            hour_slot: hour,
            content_id: item.content_id ?? item.id,
            chapter_id: item.chapter_id ?? null,
            content_type: item.program_type ?? item.type,
            start_offset_seconds: offsetSeconds,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                assigningHour.value = null;
            },
        },
    );
}

function deleteSlot(slotId: number) {
    deletingSlotId.value = slotId;
    router.delete(`/admin/channels/schedule/slot/${slotId}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingSlotId.value = null;
        },
    });
}

// ─── Accessibility / Mobile Assign Modals ───
// Mode A: Clicked "Assign Show" on a specific hour row
const showHourAssignModal = ref<boolean>(false);
const targetAssignHour = ref<number>(0);
const modalCatalogSearch = ref<string>('');
const modalOffsetMinutes = ref<number>(0);

function openAssignModalForHour(hour: number) {
    targetAssignHour.value = hour;
    modalCatalogSearch.value = '';
    modalOffsetMinutes.value = 0;
    showHourAssignModal.value = true;
}

const modalFilteredCatalog = computed(() => {
    const q = modalCatalogSearch.value.trim().toLowerCase();
    if (!q) return props.catalogItems;
    return props.catalogItems.filter(
        (item) =>
            item.title.toLowerCase().includes(q) ||
            (item.genre || '').toLowerCase().includes(q) ||
            (item.series_title || '').toLowerCase().includes(q),
    );
});

function pickCatalogItemForHour(item: CatalogMediaItem) {
    showHourAssignModal.value = false;
    assignItemToHour(item, targetAssignHour.value, Math.max(0, modalOffsetMinutes.value * 60));
}

// Mode B: Clicked "Assign" on a Catalog item in the drawer -> pick which hour
const showItemHourPickerModal = ref<boolean>(false);
const pendingCatalogItem = ref<CatalogMediaItem | null>(null);
const selectedHourInPicker = ref<number>(new Date().getHours());

function openHourPickerForItem(item: CatalogMediaItem) {
    pendingCatalogItem.value = item;
    selectedHourInPicker.value = new Date().getHours();
    showItemHourPickerModal.value = true;
}

function confirmAssignItemToPickedHour() {
    if (!pendingCatalogItem.value) return;
    const item = pendingCatalogItem.value;
    const hour = selectedHourInPicker.value;
    showItemHourPickerModal.value = false;
    pendingCatalogItem.value = null;
    assignItemToHour(item, hour, 0);
}

// ─── Channel Settings Modal ───
const showSettingsModal = ref<boolean>(false);
const settingsForm = useForm({
    name: activeChannel.value?.name || '',
    theme_genre: activeChannel.value?.theme_genre || '',
    description: activeChannel.value?.description || '',
    vast_tag_url: activeChannel.value?.vast_tag_url || '',
    is_active: activeChannel.value?.is_active ?? true,
});

function openSettingsModal() {
    if (!activeChannel.value) return;
    settingsForm.name = activeChannel.value.name || '';
    settingsForm.theme_genre = activeChannel.value.theme_genre || '';
    settingsForm.description = activeChannel.value.description || '';
    settingsForm.vast_tag_url = activeChannel.value.vast_tag_url || '';
    settingsForm.is_active = Boolean(activeChannel.value.is_active);
    settingsForm.clearErrors();
    showSettingsModal.value = true;
}

function submitChannelSettings() {
    if (!activeChannel.value) return;
    settingsForm.put(`/admin/channels/${activeChannel.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            showSettingsModal.value = false;
        },
    });
}

// ─── 1-Click Smart-Shuffle (7 Days) ───
const showShuffleConfirmModal = ref<boolean>(false);
const shuffleOnlyEmpty = ref<boolean>(true);
const isShuffling = ref<boolean>(false);

function confirmSmartShuffle() {
    if (!activeChannel.value || isShuffling.value) return;
    isShuffling.value = true;

    router.post(
        `/admin/channels/${activeChannel.value.id}/smart-shuffle`,
        {
            date: currentDate.value,
            start_date: currentDate.value,
            only_empty: shuffleOnlyEmpty.value,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                isShuffling.value = false;
                showShuffleConfirmModal.value = false;
            },
        },
    );
}
</script>

<template>
    <AdminDashboardLayout title="24/7 Live Channels" header-title="24/7 Broadcast Schedule Planner">
        <template #header-actions>
            <div class="sched-header-actions">
                <button
                    type="button"
                    class="sched-btn-outline"
                    :disabled="!activeChannel"
                    @click="openSettingsModal"
                >
                    <i class="fa-solid fa-sliders"></i>
                    <span>Channel Settings</span>
                </button>

                <button
                    type="button"
                    class="sched-btn-primary"
                    :disabled="!activeChannel || isShuffling"
                    @click="showShuffleConfirmModal = true"
                >
                    <span v-if="isShuffling" class="sched-btn-spinner"></span>
                    <i v-else class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>{{ isShuffling ? 'Shuffling 7 Days...' : 'Smart-Shuffle (7 Days)' }}</span>
                </button>
            </div>
        </template>

        <div class="sched-dashboard">
            <!-- Channel Tabs + Date Control Bar -->
            <section class="sched-toolbar">
                <div class="sched-channel-tabs" role="tablist" aria-label="Broadcast Channels">
                    <button
                        v-for="(ch, idx) in channels"
                        :key="ch.id"
                        type="button"
                        role="tab"
                        :aria-selected="ch.id === currentChannelId"
                        class="sched-ch-tab"
                        :class="{ active: ch.id === currentChannelId }"
                        @click="handleChannelTabClick(ch.id)"
                    >
                        <div class="sched-ch-tab-head">
                            <span class="sched-ch-num">CH {{ ch.channel_number ?? idx + 1 }}</span>
                            <span class="sched-status-dot" :class="{ live: ch.is_active }"></span>
                        </div>
                        <div class="sched-ch-name">{{ ch.name }}</div>
                        <div v-if="ch.theme_genre" class="sched-ch-genre">{{ ch.theme_genre }}</div>
                    </button>
                </div>

                <div class="sched-date-box">
                    <label for="broadcastDate" class="sched-date-label">
                        <i class="fa-regular fa-calendar"></i> Broadcast Date (UTC)
                    </label>
                    <input
                        id="broadcastDate"
                        type="date"
                        class="sched-date-input"
                        :value="currentDate"
                        @change="handleDateChange"
                    />
                </div>
            </section>

            <!-- KPI / Format Overview Strip -->
            <section class="sched-kpi-strip">
                <div class="sched-kpi-card">
                    <span class="kpi-label">Filled Slots</span>
                    <strong class="kpi-value">{{ filledHoursCount }} / 24 Hours</strong>
                </div>
                <div class="sched-kpi-card">
                    <span class="kpi-label">Empty Gaps</span>
                    <strong class="kpi-value" :class="{ warn: 24 - filledHoursCount > 0 }">
                        {{ 24 - filledHoursCount }} Slots
                    </strong>
                </div>
                <div class="sched-kpi-card">
                    <span class="kpi-label">Broadcast Cadence</span>
                    <strong class="kpi-value">40m Content / 20m Commercials</strong>
                </div>
                <div class="sched-kpi-card">
                    <span class="kpi-label">VAST Integration</span>
                    <strong class="kpi-value">
                        {{ activeChannel?.vast_tag_url ? 'IMA Tag Active' : 'Internal Ad Rotation' }}
                    </strong>
                </div>
            </section>

            <!-- Split Workspace: Catalog Drawer + 24-Hour Timeline -->
            <div class="sched-workspace">
                <!-- Left / Top: Catalog Media Drawer -->
                <aside class="catalog-drawer" aria-label="Published Catalog Media Drawer">
                    <div class="drawer-header">
                        <div>
                            <h2 class="drawer-title">Catalog Media</h2>
                            <p class="drawer-sub">Drag onto any hour slot or click Assign.</p>
                        </div>
                        <span class="drawer-count">{{ filteredCatalog.length }}</span>
                    </div>

                    <div class="drawer-search-wrap">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input
                            v-model="searchQuery"
                            type="search"
                            placeholder="Search movies, episodes, shorts..."
                            class="drawer-search-input"
                        />
                    </div>

                    <div class="drawer-filter-pills">
                        <button
                            v-for="tab in (['all', 'movie', 'episode', 'short'] as const)"
                            :key="tab"
                            type="button"
                            class="filter-pill"
                            :class="{ active: typeFilter === tab }"
                            @click="typeFilter = tab"
                        >
                            {{ tab === 'all' ? 'All' : tab === 'movie' ? 'Movies' : tab === 'episode' ? 'Episodes' : 'Shorts' }}
                        </button>
                    </div>

                    <div class="drawer-list">
                        <div
                            v-for="item in filteredCatalog"
                            :key="`${item.type}-${item.id}`"
                            class="drawer-item"
                            draggable="true"
                            @dragstart="onDragStart($event, item)"
                            @dragend="onDragEnd"
                        >
                            <img
                                :src="item.thumbnail_url || '/images/carrusel1_pc.jpeg'"
                                :alt="item.title"
                                class="drawer-thumb"
                            />
                            <div class="drawer-item-info">
                                <div class="drawer-item-badges">
                                    <span class="item-type-tag">{{ item.type }}</span>
                                    <span class="item-dur-tag">
                                        {{ formatDuration(item.duration_seconds, item.duration_formatted) }}
                                    </span>
                                </div>
                                <div class="drawer-item-title" :title="item.title">{{ item.title }}</div>
                                <div v-if="item.series_title || item.genre" class="drawer-item-sub">
                                    {{ item.series_title ? `${item.series_title} • ` : '' }}{{ item.genre || '' }}
                                </div>
                            </div>
                            <button
                                type="button"
                                class="drawer-assign-btn"
                                title="Assign to hour slot"
                                @click="openHourPickerForItem(item)"
                            >
                                Assign
                            </button>
                        </div>

                        <div v-if="filteredCatalog.length === 0" class="drawer-empty">
                            No published catalog items match your filter.
                        </div>
                    </div>
                </aside>

                <!-- Right / Main: 24-Hour Broadcast Timeline Grid -->
                <section class="timeline-panel" aria-label="24-Hour Broadcast Timeline">
                    <div class="timeline-header">
                        <div>
                            <h2 class="timeline-title">
                                24-Hour Timeline — {{ activeChannel?.name || 'Channel' }} ({{ currentDate }})
                            </h2>
                            <div class="timeline-legend">
                                <span class="legend-item">
                                    <span class="legend-swatch blue"></span> Content Blocks (4 × 10m = 40m)
                                </span>
                                <span class="legend-item">
                                    <span class="legend-swatch green"></span> Commercial Pods (4 × 5m = 20m)
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="timeline-rows">
                        <div
                            v-for="hour in hours"
                            :key="`hour-${hour}`"
                            class="timeline-row"
                            :class="{
                                'is-assigned': Boolean(scheduleByHour[hour]),
                                'is-empty': !scheduleByHour[hour],
                                'is-drag-over': dragOverHour === hour,
                                'is-loading': assigningHour === hour,
                            }"
                            @dragover.prevent="onDragOver(hour)"
                            @dragleave="onDragLeave(hour)"
                            @drop="onDrop($event, hour)"
                        >
                            <!-- Hour Label Column -->
                            <div class="hour-col">
                                <span class="hour-range">{{ formatHourRange(hour) }}</span>
                                <span class="hour-utc-tag">UTC</span>
                            </div>

                            <!-- Assigned Slot Content + 40/20 Visual Breakdown -->
                            <div v-if="scheduleByHour[hour]" class="slot-assigned-body">
                                <div class="slot-top-row">
                                    <div class="slot-media-meta">
                                        <img
                                            :src="slotThumb(scheduleByHour[hour]!)"
                                            :alt="slotTitle(scheduleByHour[hour]!)"
                                            class="slot-thumb"
                                        />
                                        <div class="slot-text">
                                            <div class="slot-title-line">
                                                <strong class="slot-title">{{ slotTitle(scheduleByHour[hour]!) }}</strong>
                                                <span class="slot-type-pill">{{ slotType(scheduleByHour[hour]!) }}</span>
                                                <span class="slot-offset-pill">
                                                    Offset {{ formatOffsetLabel(scheduleByHour[hour]!) }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="slot-actions">
                                        <button
                                            type="button"
                                            class="slot-replace-btn"
                                            title="Replace Show"
                                            @click="openAssignModalForHour(hour)"
                                        >
                                            <i class="fa-solid fa-repeat"></i>
                                            <span>Replace</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="slot-delete-btn"
                                            title="Remove Slot"
                                            :disabled="deletingSlotId === scheduleByHour[hour]!.id"
                                            @click="deleteSlot(scheduleByHour[hour]!.id)"
                                        >
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- 40/20 Breakdown Bar (4 Blue Content + 4 Green Ad Pods) -->
                                <div class="breakdown-bar" aria-label="40/20 Broadcast Breakdown">
                                    <div
                                        v-for="(seg, segIdx) in broadcastSegments"
                                        :key="`seg-${hour}-${segIdx}`"
                                        class="breakdown-seg"
                                        :class="seg.kind === 'content' ? 'seg-blue' : 'seg-green'"
                                        :style="{ flex: seg.duration }"
                                        :title="`${seg.label} • ${seg.range}`"
                                    >
                                        <span class="seg-text">{{ seg.kind === 'content' ? '10m' : '5m' }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Unassigned Slot Drop Zone -->
                            <div v-else class="slot-empty-zone">
                                <div class="empty-warning-text">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                    <span>Empty Hour Slot (Drag &amp; drop media here)</span>
                                </div>
                                <button
                                    type="button"
                                    class="assign-show-btn"
                                    @click="openAssignModalForHour(hour)"
                                >
                                    <i class="fa-solid fa-plus"></i> Assign Show
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <!-- Modal 1: Assign Show to Specific Hour -->
        <Teleport to="body">
            <div v-if="showHourAssignModal" class="sched-modal-backdrop" @click.self="showHourAssignModal = false">
                <div class="sched-modal" role="dialog" aria-modal="true" aria-label="Assign Show to Hour Slot">
                    <div class="sched-modal-header">
                        <h3>Assign Show to {{ formatHourRange(targetAssignHour) }} UTC</h3>
                        <button type="button" class="modal-x" @click="showHourAssignModal = false">&times;</button>
                    </div>
                    <div class="sched-modal-body">
                        <div class="modal-controls-row">
                            <input
                                v-model="modalCatalogSearch"
                                type="search"
                                class="sched-input"
                                placeholder="Filter published catalog..."
                            />
                            <div class="offset-input-wrap">
                                <label>Start Offset (min)</label>
                                <input
                                    v-model.number="modalOffsetMinutes"
                                    type="number"
                                    min="0"
                                    max="180"
                                    class="sched-input small"
                                />
                            </div>
                        </div>
                        <div class="modal-catalog-list">
                            <button
                                v-for="item in modalFilteredCatalog"
                                :key="`pick-${item.type}-${item.id}`"
                                type="button"
                                class="modal-catalog-row"
                                @click="pickCatalogItemForHour(item)"
                            >
                                <img
                                    :src="item.thumbnail_url || '/images/carrusel1_pc.jpeg'"
                                    :alt="item.title"
                                    class="drawer-thumb"
                                />
                                <div class="modal-row-text">
                                    <strong>{{ item.title }}</strong>
                                    <span>{{ item.type }} • {{ formatDuration(item.duration_seconds, item.duration_formatted) }}</span>
                                </div>
                                <span class="pick-cta">Select</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal 2: Pick Hour for Selected Catalog Item (Mobile/A11y) -->
        <Teleport to="body">
            <div v-if="showItemHourPickerModal && pendingCatalogItem" class="sched-modal-backdrop" @click.self="showItemHourPickerModal = false">
                <div class="sched-modal compact" role="dialog" aria-modal="true" aria-label="Choose Broadcast Hour">
                    <div class="sched-modal-header">
                        <h3>Assign "{{ pendingCatalogItem.title }}"</h3>
                        <button type="button" class="modal-x" @click="showItemHourPickerModal = false">&times;</button>
                    </div>
                    <div class="sched-modal-body">
                        <label class="field-label" for="pickerHourSelect">Choose Broadcast Hour ({{ currentDate }} UTC)</label>
                        <select id="pickerHourSelect" v-model.number="selectedHourInPicker" class="sched-input">
                            <option v-for="h in hours" :key="`opt-${h}`" :value="h">
                                {{ formatHourRange(h) }} {{ scheduleByHour[h] ? `(Replace: ${slotTitle(scheduleByHour[h]!)})` : '(Empty)' }}
                            </option>
                        </select>
                        <div class="modal-footer-actions">
                            <button type="button" class="sched-btn-outline" @click="showItemHourPickerModal = false">Cancel</button>
                            <button type="button" class="sched-btn-primary" @click="confirmAssignItemToPickedHour">
                                Assign to Slot
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal 3: Channel Settings -->
        <Teleport to="body">
            <div v-if="showSettingsModal" class="sched-modal-backdrop" @click.self="showSettingsModal = false">
                <div class="sched-modal" role="dialog" aria-modal="true" aria-label="Channel Settings">
                    <div class="sched-modal-header">
                        <h3>Channel Settings — {{ activeChannel?.name }}</h3>
                        <button type="button" class="modal-x" @click="showSettingsModal = false">&times;</button>
                    </div>
                    <form class="sched-modal-body" @submit.prevent="submitChannelSettings">
                        <div class="form-field">
                            <label class="field-label">Channel Name</label>
                            <input v-model="settingsForm.name" type="text" class="sched-input" required />
                            <span v-if="settingsForm.errors.name" class="field-err">{{ settingsForm.errors.name }}</span>
                        </div>

                        <div class="form-field">
                            <label class="field-label">Genre Theme</label>
                            <input
                                v-model="settingsForm.theme_genre"
                                type="text"
                                class="sched-input"
                                placeholder="e.g. Action & Sci-Fi"
                            />
                            <span v-if="settingsForm.errors.theme_genre" class="field-err">{{ settingsForm.errors.theme_genre }}</span>
                        </div>

                        <div class="form-field">
                            <label class="field-label">Description</label>
                            <textarea
                                v-model="settingsForm.description"
                                rows="3"
                                class="sched-input"
                                placeholder="Public description shown in the Live TV EPG dock..."
                            ></textarea>
                            <span v-if="settingsForm.errors.description" class="field-err">{{ settingsForm.errors.description }}</span>
                        </div>

                        <div class="form-field">
                            <label class="field-label">Google IMA / VAST Tag URL (Optional)</label>
                            <input
                                v-model="settingsForm.vast_tag_url"
                                type="url"
                                class="sched-input"
                                placeholder="https://pubads.g.doubleclick.net/gampad/ads?..."
                            />
                            <span v-if="settingsForm.errors.vast_tag_url" class="field-err">{{ settingsForm.errors.vast_tag_url }}</span>
                        </div>

                        <label class="checkbox-field">
                            <input v-model="settingsForm.is_active" type="checkbox" />
                            <span>Channel Active (Broadcasting 24/7)</span>
                        </label>

                        <div class="modal-footer-actions">
                            <button type="button" class="sched-btn-outline" @click="showSettingsModal = false">
                                Cancel
                            </button>
                            <button type="submit" class="sched-btn-primary" :disabled="settingsForm.processing">
                                {{ settingsForm.processing ? 'Saving...' : 'Save Settings' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal 4: Smart-Shuffle Confirmation -->
        <Teleport to="body">
            <div v-if="showShuffleConfirmModal" class="sched-modal-backdrop" @click.self="showShuffleConfirmModal = false">
                <div class="sched-modal compact" role="dialog" aria-modal="true" aria-label="Smart-Shuffle Confirmation">
                    <div class="sched-modal-header">
                        <h3>Smart-Shuffle (7 Days)</h3>
                        <button type="button" class="modal-x" @click="showShuffleConfirmModal = false">&times;</button>
                    </div>
                    <div class="sched-modal-body">
                        <p class="confirm-copy">
                            Populate 24-hour broadcast slots for <strong>{{ activeChannel?.name }}</strong> across the next 7 days starting <strong>{{ currentDate }}</strong> using published catalog content and 40/20 commercial pods.
                        </p>
                        <label class="checkbox-field" style="margin-bottom: 1rem;">
                            <input v-model="shuffleOnlyEmpty" type="checkbox" />
                            <span>Fill empty slots only (preserve manually scheduled shows)</span>
                        </label>
                        <div class="modal-footer-actions">
                            <button
                                type="button"
                                class="sched-btn-outline"
                                :disabled="isShuffling"
                                @click="showShuffleConfirmModal = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                class="sched-btn-primary"
                                :disabled="isShuffling"
                                @click="confirmSmartShuffle"
                            >
                                <span v-if="isShuffling" class="sched-btn-spinner"></span>
                                <span>{{ isShuffling ? 'Generating Schedule...' : 'Confirm Smart-Shuffle' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </AdminDashboardLayout>
</template>

<style scoped>
.sched-dashboard {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    color: #f3f4f8;
}

.sched-header-actions {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.sched-btn-primary,
.sched-btn-outline {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.6rem 1.15rem;
    border-radius: 10px;
    font-size: 0.86rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.sched-btn-primary {
    background: #e8445a;
    border: 1px solid #e8445a;
    color: #fff;
}

.sched-btn-primary:hover:not(:disabled) {
    background: #d1354a;
}

.sched-btn-primary:disabled,
.sched-btn-outline:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.sched-btn-outline {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.16);
    color: #fff;
}

.sched-btn-outline:hover:not(:disabled) {
    border-color: #e8445a;
    background: rgba(232, 68, 90, 0.12);
}

.sched-btn-spinner {
    width: 14px;
    height: 14px;
    border: 2px solid rgba(255, 255, 255, 0.35);
    border-top-color: #fff;
    border-radius: 50%;
    animation: sched-spin 0.75s linear infinite;
}

@keyframes sched-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Toolbar */
.sched-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    justify-content: space-between;
    gap: 1rem;
}

.sched-channel-tabs {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 0.75rem;
    flex: 1;
}

.sched-ch-tab {
    text-align: left;
    padding: 0.85rem 1rem;
    border-radius: 12px;
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.09);
    color: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
}

.sched-ch-tab:hover {
    border-color: rgba(232, 68, 90, 0.5);
}

.sched-ch-tab.active {
    background: linear-gradient(135deg, rgba(232, 68, 90, 0.2), #181a27);
    border-color: #e8445a;
}

.sched-ch-tab-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0.25rem;
}

.sched-ch-num {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.1em;
    color: #e8445a;
}

.sched-status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #64748b;
}

.sched-status-dot.live {
    background: #22c55e;
    box-shadow: 0 0 8px rgba(34, 197, 94, 0.6);
}

.sched-ch-name {
    font-size: 0.95rem;
    font-weight: 700;
}

.sched-ch-genre {
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.6);
}

.sched-date-box {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.09);
    border-radius: 12px;
    padding: 0.75rem 1rem;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 0.35rem;
    min-width: 210px;
}

.sched-date-label {
    font-size: 0.74rem;
    color: rgba(255, 255, 255, 0.65);
    font-weight: 600;
}

.sched-date-input {
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.15);
    color: #fff;
    border-radius: 8px;
    padding: 0.42rem 0.65rem;
    font-size: 0.86rem;
    color-scheme: dark;
}

/* KPI Strip */
.sched-kpi-strip {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.85rem;
}

.sched-kpi-card {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 12px;
    padding: 0.85rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.kpi-label {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: rgba(255, 255, 255, 0.55);
}

.kpi-value {
    font-size: 0.95rem;
    font-weight: 700;
    color: #fff;
}

.kpi-value.warn {
    color: #fbbf24;
}

/* Split Workspace */
.sched-workspace {
    display: grid;
    grid-template-columns: 340px minmax(0, 1fr);
    gap: 1.25rem;
    align-items: start;
}

/* Catalog Drawer */
.catalog-drawer {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px;
    padding: 1rem;
    position: sticky;
    top: 76px;
    max-height: calc(100vh - 100px);
    display: flex;
    flex-direction: column;
    gap: 0.8rem;
}

.drawer-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.drawer-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
}

.drawer-sub {
    margin: 0.15rem 0 0;
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.6);
}

.drawer-count {
    padding: 0.2rem 0.6rem;
    border-radius: 999px;
    background: rgba(232, 68, 90, 0.18);
    color: #ff8a9b;
    font-size: 0.75rem;
    font-weight: 700;
}

.drawer-search-wrap {
    position: relative;
    display: flex;
    align-items: center;
}

.drawer-search-wrap i {
    position: absolute;
    left: 11px;
    color: rgba(255, 255, 255, 0.45);
    font-size: 0.82rem;
}

.drawer-search-input {
    width: 100%;
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 8px;
    padding: 0.5rem 0.75rem 0.5rem 2.1rem;
    color: #fff;
    font-size: 0.84rem;
}

.drawer-filter-pills {
    display: flex;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.filter-pill {
    padding: 0.28rem 0.65rem;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(255, 255, 255, 0.04);
    color: rgba(255, 255, 255, 0.72);
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
}

.filter-pill.active {
    background: #e8445a;
    border-color: #e8445a;
    color: #fff;
}

.drawer-list {
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    padding-right: 0.2rem;
}

.drawer-item {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.55rem;
    border-radius: 10px;
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.08);
    cursor: grab;
    transition: border-color 0.2s, transform 0.15s;
}

.drawer-item:hover {
    border-color: rgba(232, 68, 90, 0.5);
}

.drawer-item:active {
    cursor: grabbing;
}

.drawer-thumb {
    width: 56px;
    height: 36px;
    border-radius: 6px;
    object-fit: cover;
    flex-shrink: 0;
    background: #07080d;
}

.drawer-item-info {
    min-width: 0;
    flex: 1;
}

.drawer-item-badges {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    margin-bottom: 0.15rem;
}

.item-type-tag {
    font-size: 0.62rem;
    text-transform: uppercase;
    font-weight: 700;
    color: #ff8a9b;
    background: rgba(232, 68, 90, 0.16);
    padding: 0.08rem 0.38rem;
    border-radius: 4px;
}

.item-dur-tag {
    font-size: 0.64rem;
    color: rgba(255, 255, 255, 0.58);
}

.drawer-item-title {
    font-size: 0.82rem;
    font-weight: 600;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.drawer-item-sub {
    font-size: 0.7rem;
    color: rgba(255, 255, 255, 0.52);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.drawer-assign-btn {
    padding: 0.32rem 0.62rem;
    border-radius: 7px;
    border: 1px solid rgba(232, 68, 90, 0.45);
    background: rgba(232, 68, 90, 0.14);
    color: #ff8a9b;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
    flex-shrink: 0;
}

.drawer-assign-btn:hover {
    background: #e8445a;
    color: #fff;
}

.drawer-empty {
    text-align: center;
    padding: 1.5rem 0.5rem;
    color: rgba(255, 255, 255, 0.5);
    font-size: 0.82rem;
}

/* Timeline Panel */
.timeline-panel {
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px;
    padding: 1.1rem;
}

.timeline-header {
    margin-bottom: 1rem;
}

.timeline-title {
    margin: 0 0 0.45rem;
    font-size: 1.08rem;
    font-weight: 700;
}

.timeline-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    font-size: 0.76rem;
    color: rgba(255, 255, 255, 0.7);
}

.legend-item {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
}

.legend-swatch {
    width: 12px;
    height: 12px;
    border-radius: 3px;
}

.legend-swatch.blue {
    background: #3b82f6;
}

.legend-swatch.green {
    background: #22c55e;
}

.timeline-rows {
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.timeline-row {
    display: grid;
    grid-template-columns: 126px minmax(0, 1fr);
    gap: 0.9rem;
    align-items: center;
    padding: 0.75rem 0.85rem;
    border-radius: 12px;
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.08);
    transition: all 0.2s ease;
}

.timeline-row.is-empty {
    border: 1px dashed rgba(251, 191, 36, 0.45);
    background: rgba(251, 191, 36, 0.04);
}

.timeline-row.is-drag-over {
    border: 1.5px solid #e8445a;
    background: rgba(232, 68, 90, 0.14);
    transform: scale(1.005);
}

.timeline-row.is-loading {
    opacity: 0.65;
}

.hour-col {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
}

.hour-range {
    font-size: 0.85rem;
    font-weight: 700;
    color: #fff;
    font-variant-numeric: tabular-nums;
}

.hour-utc-tag {
    font-size: 0.66rem;
    color: rgba(255, 255, 255, 0.48);
    letter-spacing: 0.08em;
}

.slot-assigned-body {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    min-width: 0;
}

.slot-top-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.slot-media-meta {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
}

.slot-thumb {
    width: 48px;
    height: 30px;
    border-radius: 5px;
    object-fit: cover;
    flex-shrink: 0;
}

.slot-text {
    min-width: 0;
}

.slot-title-line {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
}

.slot-title {
    font-size: 0.88rem;
    color: #fff;
}

.slot-type-pill {
    font-size: 0.66rem;
    font-weight: 700;
    text-transform: uppercase;
    padding: 0.1rem 0.45rem;
    border-radius: 4px;
    background: rgba(59, 130, 246, 0.2);
    color: #93c5fd;
}

.slot-offset-pill {
    font-size: 0.68rem;
    color: rgba(255, 255, 255, 0.62);
    background: rgba(255, 255, 255, 0.06);
    padding: 0.1rem 0.45rem;
    border-radius: 4px;
    font-variant-numeric: tabular-nums;
}

.slot-actions {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-shrink: 0;
}

.slot-replace-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    background: rgba(255, 255, 255, 0.07);
    border: 1px solid rgba(255, 255, 255, 0.12);
    color: #fff;
    padding: 0.3rem 0.6rem;
    border-radius: 7px;
    font-size: 0.74rem;
    cursor: pointer;
}

.slot-replace-btn:hover {
    border-color: #e8445a;
}

.slot-delete-btn {
    width: 30px;
    height: 30px;
    border-radius: 7px;
    border: 1px solid rgba(239, 68, 68, 0.35);
    background: rgba(239, 68, 68, 0.12);
    color: #fca5a5;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.slot-delete-btn:hover:not(:disabled) {
    background: #ef4444;
    color: #fff;
}

/* 40/20 Breakdown Bar */
.breakdown-bar {
    display: flex;
    width: 100%;
    height: 18px;
    border-radius: 6px;
    overflow: hidden;
    gap: 2px;
    background: rgba(255, 255, 255, 0.04);
}

.breakdown-seg {
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.62rem;
    font-weight: 700;
    color: #fff;
}

.seg-blue {
    background: linear-gradient(180deg, #3b82f6, #2563eb);
}

.seg-green {
    background: linear-gradient(180deg, #22c55e, #16a34a);
}

/* Empty Slot */
.slot-empty-zone {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.empty-warning-text {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    color: #fcd34d;
    font-size: 0.84rem;
    font-weight: 500;
}

.assign-show-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.38rem 0.8rem;
    border-radius: 8px;
    background: rgba(232, 68, 90, 0.16);
    border: 1px solid rgba(232, 68, 90, 0.45);
    color: #ff8a9b;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
}

.assign-show-btn:hover {
    background: #e8445a;
    color: #fff;
}

/* Modals */
.sched-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(5, 6, 12, 0.8);
    backdrop-filter: blur(8px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
}

.sched-modal {
    width: 100%;
    max-width: 580px;
    background: #14151f;
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 16px;
    color: #fff;
    overflow: hidden;
    box-shadow: 0 24px 70px rgba(0, 0, 0, 0.65);
}

.sched-modal.compact {
    max-width: 440px;
}

.sched-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}

.sched-modal-header h3 {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 700;
}

.modal-x {
    background: none;
    border: none;
    color: rgba(255, 255, 255, 0.65);
    font-size: 1.5rem;
    line-height: 1;
    cursor: pointer;
}

.sched-modal-body {
    padding: 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.modal-controls-row {
    display: flex;
    gap: 0.75rem;
    align-items: flex-end;
}

.offset-input-wrap {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.74rem;
    color: rgba(255, 255, 255, 0.68);
}

.sched-input {
    width: 100%;
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 8px;
    padding: 0.55rem 0.75rem;
    color: #fff;
    font-size: 0.86rem;
}

.sched-input.small {
    width: 100px;
}

.modal-catalog-list {
    max-height: 340px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.modal-catalog-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.55rem 0.7rem;
    border-radius: 10px;
    background: #0d0e15;
    border: 1px solid rgba(255, 255, 255, 0.08);
    color: #fff;
    text-align: left;
    cursor: pointer;
}

.modal-catalog-row:hover {
    border-color: #e8445a;
}

.modal-row-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.modal-row-text strong {
    font-size: 0.85rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.modal-row-text span {
    font-size: 0.73rem;
    color: rgba(255, 255, 255, 0.58);
}

.pick-cta {
    font-size: 0.76rem;
    font-weight: 600;
    color: #e8445a;
}

.form-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.field-label {
    font-size: 0.8rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.82);
}

.field-err {
    font-size: 0.75rem;
    color: #fca5a5;
}

.checkbox-field {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    font-size: 0.86rem;
    cursor: pointer;
}

.confirm-copy {
    margin: 0;
    font-size: 0.9rem;
    color: rgba(255, 255, 255, 0.78);
    line-height: 1.55;
}

.modal-footer-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.65rem;
    margin-top: 0.35rem;
}

/* Responsive */
@media (max-width: 1100px) {
    .sched-workspace {
        grid-template-columns: 1fr;
    }

    .catalog-drawer {
        position: static;
        max-height: 360px;
    }

    .sched-kpi-strip {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 640px) {
    .sched-kpi-strip {
        grid-template-columns: 1fr;
    }

    .timeline-row {
        grid-template-columns: 1fr;
    }

    .seg-text {
        display: none;
    }
}
</style>
