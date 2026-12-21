<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { formatDateID, formatIDR, getMonthNameID } from '../../Utils/formatters';

const props = defineProps({
    trend: {
        type: Object,
        default: () => ({ periode: '', days_in_month: 30, today_day: 1, items: [] }),
    },
});

const containerRef = ref(null);
const containerWidth = ref(720);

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

const items = computed(() => props.trend?.items || []);
const daysInMonth = computed(() => Number(props.trend?.days_in_month || items.value.length || 30));
const todayDay = computed(() => Number(props.trend?.today_day || 0));

const isCompact = computed(() => containerWidth.value < 520);
const svgW = computed(() => (isCompact.value ? 420 : 760));
const svgH = computed(() => (isCompact.value ? 200 : 210));
const padL = computed(() => (isCompact.value ? 78 : 88));
const padR = 18;
const padT = 26;
const padB = 34;
const axisFont = computed(() => (isCompact.value ? 11 : 10));
const chartW = computed(() => svgW.value - padL.value - padR);
const chartH = computed(() => svgH.value - padT - padB);

const maxVal = computed(() => {
    if (items.value.length === 0) return 50000;
    return Math.max(...items.value.map((d) => Number(d.amount || 0)), 50000);
});

const slotWidth = computed(() => chartW.value / Math.max(1, daysInMonth.value));
const barWidth = computed(() => Math.max(4, slotWidth.value * 0.62));

const bars = computed(() =>
    items.value.map((d, idx) => {
        const amount = Number(d.amount || 0);
        const h = (amount / maxVal.value) * chartH.value;
        const xCenter = padL.value + idx * slotWidth.value + slotWidth.value / 2;
        const y = padT + chartH.value - h;
        const isToday = Number(d.day) === todayDay.value;
        return {
            ...d,
            amount,
            h,
            xCenter,
            barX: xCenter - barWidth.value / 2,
            y,
            isToday,
        };
    })
);

function shouldShowXLabel(day) {
    const total = daysInMonth.value;
    if (day === 1 || day === total) return true;
    if (isCompact.value) {
        return day % 5 === 0 && total - day >= 2;
    }
    return true;
}
</script>

<template>
    <div ref="containerRef" class="w-full">
        <p v-if="items.length === 0" class="text-xs text-slate-400 italic py-6 text-center">
            Belum ada data pengeluaran bulanan.
        </p>

        <div v-else class="space-y-2">
            <svg :viewBox="`0 0 ${svgW} ${svgH}`" class="w-full h-auto font-sans">
                <!-- Garis bantu Y -->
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
                <line :x1="padL" :y1="padT + chartH" :x2="svgW - padR" :y2="padT + chartH" stroke="#cbd5e1" stroke-width="1" />

                <!-- Label sumbu Y (nominal) -->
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

                <!-- Batang pengeluaran per tanggal -->
                <g v-for="b in bars" :key="b.day" class="group/bar cursor-pointer">
                    <rect
                        :x="b.barX"
                        :y="b.amount > 0 ? Math.min(b.y, padT + chartH - 3) : padT + chartH - 2"
                        :width="barWidth"
                        :height="b.amount > 0 ? Math.max(3, b.h) : 2"
                        :rx="Math.min(4, barWidth / 2)"
                        :fill="b.isToday ? '#e11d48' : (b.amount > 0 ? '#4f46e5' : '#e2e8f0')"
                        class="transition-opacity group-hover/bar:opacity-85"
                    />
                    <rect
                        :x="b.xCenter - slotWidth / 2"
                        :y="padT"
                        :width="slotWidth"
                        :height="chartH"
                        fill="transparent"
                    />
                    <rect
                        :x="Math.min(Math.max(b.xCenter - 66, 4), svgW - 136)"
                        :y="Math.max(b.y - 34, 2)"
                        width="132"
                        height="26"
                        rx="7"
                        fill="#0f172a"
                        class="opacity-0 group-hover/bar:opacity-100 transition-opacity duration-150 pointer-events-none"
                    />
                    <text
                        :x="Math.min(Math.max(b.xCenter, 70), svgW - 70)"
                        :y="Math.max(b.y - 17, 19)"
                        fill="#ffffff"
                        font-size="10"
                        font-weight="bold"
                        text-anchor="middle"
                        class="opacity-0 group-hover/bar:opacity-100 transition-opacity duration-150 pointer-events-none"
                    >
                        Tgl {{ b.day }}: {{ formatIDR(b.amount) }}
                    </text>
                </g>

                <!-- Label sumbu X (tanggal 1..jumlah hari bulan berjalan) -->
                <template v-for="b in bars" :key="`x-${b.day}`">
                    <text
                        v-if="shouldShowXLabel(b.day)"
                        :x="b.xCenter"
                        :y="svgH - 12"
                        :fill="b.isToday ? '#e11d48' : '#64748b'"
                        :font-size="isCompact ? 10 : 9.5"
                        font-weight="bold"
                        text-anchor="middle"
                    >
                        {{ b.day }}
                    </text>
                </template>
            </svg>

            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-400 font-semibold px-1">
                <span>Sumbu X: Tanggal (1–{{ daysInMonth }} {{ getMonthNameID(trend.periode) }})</span>
                <span class="inline-flex items-center gap-3">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-sm bg-indigo-600" /> Pengeluaran Harian
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-sm bg-rose-600" /> Hari Ini ({{ formatDateID(items[todayDay - 1]?.date) }})
                    </span>
                </span>
            </div>
        </div>
    </div>
</template>
