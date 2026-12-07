<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = withDefaults(
    defineProps<{
        slotId?: string;
        format?: 'auto' | 'horizontal' | 'rectangle';
        label?: string;
    }>(),
    {
        slotId: '',
        format: 'auto',
        label: 'Advertisement',
    },
);

const page = usePage<any>();
const adContainer = ref<HTMLElement | null>(null);
const pushed = ref(false);

const publisherId = computed<string>(() => {
    const raw = page.props?.adsense?.publisher_id ?? '';
    return typeof raw === 'string' ? raw.trim() : '';
});

const trimmedSlotId = computed<string>(() => (props.slotId ?? '').trim());
const canRenderAd = computed<boolean>(() => Boolean(publisherId.value && trimmedSlotId.value));

const formatStyle = computed<Record<string, string>>(() => {
    if (props.format === 'horizontal') {
        return { display: 'block', minHeight: '90px' };
    }
    if (props.format === 'rectangle') {
        return { display: 'block', minHeight: '250px' };
    }
    return { display: 'block', minHeight: '100px' };
});

onMounted(() => {
    if (!canRenderAd.value || pushed.value || typeof window === 'undefined') {
        return;
    }

    try {
        const w = window as unknown as { adsbygoogle?: unknown[] };
        w.adsbygoogle = w.adsbygoogle || [];
        w.adsbygoogle.push({});
        pushed.value = true;
    } catch {
        // Ignore ad-blocker or script-not-ready errors safely
    }
});
</script>

<template>
    <aside
        v-if="canRenderAd"
        ref="adContainer"
        class="adsense-slot-wrapper"
        aria-label="Advertisement"
    >
        <div class="adsense-label">
            <span>{{ label }}</span>
        </div>
        <div class="adsense-unit-box">
            <ins
                class="adsbygoogle"
                :style="formatStyle"
                :data-ad-client="publisherId"
                :data-ad-slot="trimmedSlotId"
                :data-ad-format="format"
                data-full-width-responsive="true"
            />
        </div>
    </aside>
</template>

<style scoped>
.adsense-slot-wrapper {
    width: 100%;
    max-width: 1120px;
    margin: 1rem auto;
    padding: 0.75rem 1rem 1rem;
    border-radius: 12px;
    background: rgba(15, 18, 46, 0.55);
    border: 1px solid rgba(255, 255, 255, 0.08);
    text-align: center;
    clear: both;
    position: relative;
    overflow: hidden;
    box-sizing: border-box;
}

.adsense-label {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 0.5rem;
}

.adsense-label span {
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: rgba(255, 255, 255, 0.48);
}

.adsense-unit-box {
    width: 100%;
    max-width: 100%;
    overflow: hidden;
    position: relative;
    display: block;
    contain: layout;
}

.adsense-unit-box :deep(.adsbygoogle) {
    max-width: 100% !important;
    overflow: hidden !important;
    position: static !important;
}

/* Official Google AdSense best practice: collapse wrapper if an ad request returns unfilled */
.adsense-slot-wrapper:has(ins[data-ad-status="unfilled"]) {
    display: none;
}
</style>
