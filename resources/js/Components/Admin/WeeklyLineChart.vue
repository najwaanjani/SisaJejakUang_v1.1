<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { formatIDR } from '../../Utils/formatters';

const props = defineProps({
    weeklyTrend: {
        type: Object,
        default: () => ({}),
    },
    gradientId: {
        type: String,
        default: 'weeklyChartGrad',
    },
});

const containerRef = ref(null);
const containerWidth = ref(600);
const MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

function updateWidth() {
    if (containerRef.value) {
        containerWidth.value = containerRef.value.clientWidth || window.innerWidth;
    } else if (typeof window !== 'undefined') {
        containerWidth.value = window.innerWidth;
    }
}

let resizeTimer = null;
function onResize() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(updateWidth, 120);
}

onMounted(() => {
    updateWidth();
    window.addEventListener('resize', onResize);
});

onUnmounted(() => {
    clearTimeout(resizeTimer);
    window.removeEventListener('resize', onResize);
});

const items = computed(() => {
    return Object.entries(props.weeklyTrend || {}).map(([dateStr, amount]) => {
        const [, m, d] = String(dateStr).split('-');
        const label = d && m ? `${parseInt(d, 10)} ${MONTHS_SHORT[parseInt(m, 10) - 1] || m}` : dateStr;
        return { dateStr, label, amount: Number(amount || 0) };
    });
});

const isCompact = computed(() => containerWidth.value < 420);
const svgW = computed(() => (isCompact.value ? 420 : 600));
const svgH = computed(() => (isCompact.value ? 170 : 175));
const padL = computed(() => (isCompact.value ? 82 : 76));
const padR = computed(() => (isCompact.value ? 18 : 24));
const padT = 22;
const padB = computed(() => (isCompact.value ? 34 : 30));
const axisFont = computed(() => (isCompact.value ? 13 : 11));
const chartW = computed(() => svgW.value - padL.value - padR.value);
const chartH = computed(() => svgH.value - padT - padB.value);

const maxVal = computed(() => {
    if (items.value.length === 0) return 50000;
    return Math.max(...items.value.map((d) => d.amount), 50000);
});

const points = computed(() => {
    const list = items.value;
    const denom = Math.max(1, list.length - 1);
    return list.map((d, idx) => {
        const x = padL.value + idx * (chartW.value / denom);
        const y = padT + chartH.value - (d.amount / maxVal.value) * chartH.value;
        return { ...d, idx, x, y };
    });
});

const polylinePoints = computed(() => points.value.map((p) => `${p.x},${p.y}`).join(' '));

const areaPath = computed(() => {
    if (points.value.length === 0) return '';
    const first = points.value[0];
    const last = points.value[points.value.length - 1];
    const base = padT + chartH.value;
    const mid = points.value.map((p) => `L ${p.x} ${p.y}`).join(' ');
    return `M ${first.x} ${base} ${mid} L ${last.x} ${base} Z`;
});
</script>

<template>
    <div ref="containerRef" class="w-full">
        <p v-if="items.length === 0" class="text-xs text-slate-400 italic py-6 text-center">
            Belum ada data tren pengeluaran 7 hari.
        </p>
        <svg v-else :viewBox="`0 0 ${svgW} ${svgH}`" class="w-full h-auto font-sans">
            <line :x1="padL" :y1="padT" :x2="svgW - padR" :y2="padT" stroke="#f1f5f9" stroke-width="1" />
            <line
                :x1="padL"
                :y1="padT + chartH / 2"
                :x2="svgW - padR"
                :y2="padT + chartH / 2"
                stroke="#f1f5f9"
                stroke-width="1"
                stroke-dasharray="4"
            />
            <line :x1="padL" :y1="padT + chartH" :x2="svgW - padR" :y2="padT + chartH" stroke="#e2e8f0" stroke-width="1" />

            <text :x="padL - 8" :y="padT + 4" fill="#64748b" :font-size="axisFont" font-weight="bold" text-anchor="end">
                {{ formatIDR(maxVal) }}
            </text>
            <text
                :x="padL - 8"
                :y="padT + chartH / 2 + 4"
                fill="#64748b"
                :font-size="axisFont"
                font-weight="bold"
                text-anchor="end"
            >
                {{ formatIDR(maxVal / 2) }}
            </text>
            <text :x="padL - 8" :y="padT + chartH + 4" fill="#64748b" :font-size="axisFont" font-weight="bold" text-anchor="end">
                Rp 0
            </text>

            <defs>
                <linearGradient :id="gradientId" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#4f46e5" stop-opacity="0.25" />
                    <stop offset="100%" stop-color="#4f46e5" stop-opacity="0.0" />
                </linearGradient>
            </defs>

            <path :d="areaPath" :fill="`url(#${gradientId})`" />
            <polyline
                :points="polylinePoints"
                fill="none"
                stroke="#4f46e5"
                stroke-width="3"
                stroke-linecap="round"
                stroke-linejoin="round"
            />

            <g v-for="p in points" :key="p.dateStr" class="group/dot cursor-pointer">
                <circle :cx="p.x" :cy="p.y" r="5" fill="#4f46e5" stroke="#ffffff" stroke-width="2" />
                <circle :cx="p.x" :cy="p.y" r="14" fill="transparent" />
                <rect
                    :x="Math.min(Math.max(p.x - 52, 4), svgW - 108)"
                    :y="Math.max(p.y - 32, 2)"
                    width="104"
                    height="22"
                    rx="6"
                    fill="#1e293b"
                    class="opacity-0 group-hover/dot:opacity-100 transition-opacity duration-200 pointer-events-none"
                />
                <text
                    :x="Math.min(Math.max(p.x, 56), svgW - 56)"
                    :y="Math.max(p.y - 17, 17)"
                    fill="#ffffff"
                    font-size="11"
                    font-weight="bold"
                    text-anchor="middle"
                    class="opacity-0 group-hover/dot:opacity-100 transition-opacity duration-200 pointer-events-none"
                >
                    {{ formatIDR(p.amount) }}
                </text>
            </g>

            <template v-for="p in points" :key="`lbl-${p.dateStr}`">
                <text
                    v-if="!isCompact || p.idx % 2 === 0 || p.idx === points.length - 1"
                    :x="p.x"
                    :y="svgH - 8"
                    fill="#64748b"
                    :font-size="axisFont"
                    font-weight="bold"
                    text-anchor="middle"
                >
                    {{ p.label }}
                </text>
            </template>
        </svg>
    </div>
</template>
