<script setup>
import { computed, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { CalendarDays, ChevronLeft, ChevronRight, Search } from 'lucide-vue-next';
import { formatDateID, formatIDR, getMonthNameID, todayJakartaYmd } from '../../Utils/formatters';

const props = defineProps({
    calendar: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['open-day', 'open-snapshot']);

const todayStr = todayJakartaYmd();
const currentYm = todayStr.slice(0, 7);
const activeYm = computed(() => props.calendar?.periode || currentYm);

// Pencarian Lintas Bulan (debounce 250ms, min 2 char)
const searchQuery = ref('');
const searchResults = ref([]);
const searchOpen = ref(false);
const searching = ref(false);
let searchTimer = null;

onUnmounted(() => clearTimeout(searchTimer));

function onSearchInput() {
    clearTimeout(searchTimer);
    const q = searchQuery.value.trim();
    if (q.length < 2) {
        searchResults.value = [];
        searchOpen.value = false;
        return;
    }
    searchTimer = setTimeout(async () => {
        searching.value = true;
        try {
            const res = await window.axios.get('/transactions/search', { params: { q } });
            searchResults.value = res.data?.data || [];
            searchOpen.value = true;
        } catch {
            searchResults.value = [];
        } finally {
            searching.value = false;
        }
    }, 250);
}

function selectSearchResult(row) {
    searchOpen.value = false;
    searchQuery.value = '';
    searchResults.value = [];

    const targetDate = String(row.tanggal);
    const targetYm = targetDate.slice(0, 7);
    if (targetYm !== activeYm.value) {
        router.get(
            '/transactions',
            { month: targetYm },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['calendar', 'filters'],
                onSuccess: () => emit('open-day', targetDate),
            }
        );
    } else {
        emit('open-day', targetDate);
    }
}

function navigateMonth(targetYm) {
    if (!targetYm || targetYm > currentYm) return;
    router.get(
        '/transactions',
        { month: targetYm },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['calendar', 'filters'],
        }
    );
}

function shiftMonth(delta) {
    const [yr, mo] = activeYm.value.split('-').map((n) => parseInt(n, 10));
    const dt = new Date(yr, mo - 1 + delta, 1);
    const nextYm = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`;
    navigateMonth(nextYm);
}

const scoreBadge = computed(() => {
    if (!props.calendar?.bulan_lampau) {
        return { kind: 'current', label: 'Bulan Berjalan', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200' };
    }
    const sb = props.calendar?.skor_bulan;
    if (sb?.tersedia) {
        const cls =
            sb.status === 'Sehat'
                ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                : sb.status === 'Waspada'
                  ? 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100'
                  : 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100';
        return {
            kind: 'snapshot',
            label: `Skor Bulan Ini: ${sb.skor} (${sb.status})`,
            cls,
        };
    }
    if (sb?.alasan === 'sebelum_fitur') {
        return { kind: 'muted', label: 'Sebelum fitur skor bulanan', cls: 'bg-slate-100 text-slate-500 border-slate-200' };
    }
    return { kind: 'muted', label: 'Skor: Tanpa data', cls: 'bg-slate-100 text-slate-500 border-slate-200' };
});

const dayMap = computed(() => {
    const map = {};
    (props.calendar?.hari || []).forEach((h) => {
        map[h.tanggal] = h;
    });
    return map;
});

const calendarCells = computed(() => {
    const [yr, mo] = activeYm.value.split('-').map((n) => parseInt(n, 10));
    const offset = (new Date(yr, mo - 1, 1).getDay() + 6) % 7;
    const daysInMonth = Number(props.calendar?.hari_dalam_bulan || new Date(yr, mo, 0).getDate());

    const cells = [];
    for (let i = 0; i < offset; i++) {
        cells.push({ empty: true, key: `pad-${i}` });
    }
    for (let d = 1; d <= daysInMonth; d++) {
        const dateStr = `${activeYm.value}-${String(d).padStart(2, '0')}`;
        const info = dayMap.value[dateStr] || null;
        const level = Number(info?.level || 0);
        const isToday = dateStr === todayStr;
        const isFuture = dateStr > todayStr;
        const isRedDate = new Date(`${dateStr}T00:00:00`).getDay() === 0;

        const levelCls =
            level === 4
                ? 'bg-rose-100/85 border-rose-300 hover:border-rose-400'
                : level === 3
                  ? 'bg-amber-100/80 border-amber-300 hover:border-amber-400'
                  : level === 2
                    ? 'bg-indigo-100/80 border-indigo-200 hover:border-indigo-400'
                    : level === 1
                      ? 'bg-indigo-50/60 border-indigo-100 hover:border-indigo-300'
                      : isRedDate
                        ? 'bg-rose-50/40 border-rose-100 hover:border-rose-300'
                        : 'bg-white border-slate-100 hover:border-indigo-200';

        cells.push({
            empty: false,
            key: dateStr,
            dayNum: d,
            dateStr,
            info,
            isToday,
            isFuture,
            isRedDate,
            levelCls,
        });
    }
    return cells;
});

const summary = computed(() => props.calendar?.ringkasan || {});
const hariTerborosText = computed(() => {
    const ht = summary.value?.hari_terboros;
    if (!ht) return '—';
    return `Tgl ${parseInt(String(ht.tanggal).slice(8, 10), 10)} (${formatIDR(ht.total)})`;
});
</script>

<template>
    <section id="u-calendar-card" class="glass-card rounded-3xl p-5 sm:p-6 shadow-sm space-y-5">
        <!-- Header & Pencarian Lintas Bulan -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h2 class="text-lg font-black text-slate-800 flex items-center gap-2">
                    <CalendarDays class="w-5 h-5 text-indigo-600" />
                    <span>Kalender Pengeluaran Harian — {{ getMonthNameID(activeYm) }}</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Klik tanggal mana saja untuk melihat rincian, mengedit, atau menambah transaksi backdate.
                </p>
            </div>

            <div class="relative w-full lg:w-80">
                <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                    id="u-cal-search"
                    v-model="searchQuery"
                    type="search"
                    placeholder="Cari transaksi lintas bulan (min. 2 huruf)..."
                    class="w-full pl-10 pr-4 py-2.5 rounded-2xl border border-slate-200 bg-white text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    @input="onSearchInput"
                />

                <div
                    v-if="searchOpen"
                    class="absolute right-0 left-0 mt-1.5 bg-white rounded-2xl shadow-xl border border-slate-200 z-30 max-h-64 overflow-y-auto divide-y divide-slate-100"
                >
                    <div v-if="searching" class="p-3 text-xs text-slate-400 text-center">Mencari...</div>
                    <div v-else-if="searchResults.length === 0" class="p-3 text-xs text-slate-400 text-center">
                        Tidak ada transaksi ditemukan.
                    </div>
                    <button
                        v-for="row in searchResults"
                        :key="row.id"
                        type="button"
                        class="w-full text-left px-4 py-2.5 hover:bg-indigo-50 flex items-center justify-between gap-2 text-xs"
                        @click="selectSearchResult(row)"
                    >
                        <div class="min-w-0">
                            <p class="font-bold text-slate-800 truncate">{{ row.keterangan }}</p>
                            <p class="text-[10px] text-slate-400 font-semibold">{{ formatDateID(row.tanggal) }}</p>
                        </div>
                        <span class="font-black text-rose-600 shrink-0">-{{ formatIDR(row.nominal) }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Navigasi Bulan & Lencana Snapshot -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    title="Bulan Sebelumnya"
                    class="p-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700"
                    @click="shiftMonth(-1)"
                >
                    <ChevronLeft class="w-4 h-4" />
                </button>
                <input
                    :value="activeYm"
                    type="month"
                    :max="currentYm"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-black text-slate-800"
                    @change="(e) => navigateMonth(e.target.value)"
                />
                <button
                    type="button"
                    title="Bulan Berikutnya"
                    :disabled="activeYm >= currentYm"
                    class="p-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 disabled:opacity-40"
                    @click="shiftMonth(1)"
                >
                    <ChevronRight class="w-4 h-4" />
                </button>
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold"
                    @click="navigateMonth(currentYm)"
                >
                    Hari Ini
                </button>
            </div>

            <button
                v-if="scoreBadge.kind === 'snapshot'"
                type="button"
                :class="scoreBadge.cls"
                class="px-3.5 py-1.5 rounded-full text-xs font-black border transition-colors"
                @click="emit('open-snapshot')"
            >
                {{ scoreBadge.label }} · Lihat Detail
            </button>
            <span
                v-else
                :class="scoreBadge.cls"
                class="px-3.5 py-1.5 rounded-full text-xs font-black border"
            >
                {{ scoreBadge.label }}
            </span>
        </div>

        <!-- Grid Kalender 7 Kolom (Senin - Minggu) -->
        <div class="space-y-1.5">
            <div class="grid grid-cols-7 gap-1.5 text-center text-[10px] sm:text-xs font-black uppercase text-slate-400">
                <div>Sen</div>
                <div>Sel</div>
                <div>Rab</div>
                <div>Kam</div>
                <div>Jum</div>
                <div>Sab</div>
                <div class="text-rose-600">Min</div>
            </div>

            <div class="grid grid-cols-7 gap-1.5">
                <template v-for="cell in calendarCells" :key="cell.key">
                    <div v-if="cell.empty" class="min-h-[58px] md:min-h-[76px]" />
                    <button
                        v-else
                        type="button"
                        :disabled="cell.isFuture"
                        :class="[
                            cell.levelCls,
                            cell.isToday ? 'ring-2 ring-indigo-500 ring-offset-1' : '',
                            cell.isFuture ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer',
                        ]"
                        class="min-w-0 min-h-[58px] md:min-h-[76px] p-1.5 md:p-2 rounded-xl border text-left flex flex-col justify-between transition-all"
                        @click="!cell.isFuture && emit('open-day', cell.dateStr)"
                    >
                        <div class="flex items-center justify-between gap-1 w-full">
                            <span
                                :class="cell.isToday ? 'text-indigo-700' : (cell.isRedDate ? 'text-rose-600' : 'text-slate-700')"
                                class="text-[11px] md:text-xs font-black"
                            >
                                {{ cell.dayNum }}
                            </span>
                            <span v-if="cell.info" class="hidden sm:inline text-[10px] font-bold text-slate-400">
                                {{ cell.info.jumlah }}x
                            </span>
                        </div>
                        <span v-if="cell.info" class="text-[10px] md:text-[11px] font-black text-rose-600 truncate w-full">
                            {{ cell.info.label_k }}
                        </span>
                        <span v-else class="text-[10px] text-slate-300 hidden md:inline">—</span>
                    </button>
                </template>
            </div>
        </div>

        <!-- Ringkasan Bulan (4 Kartu) -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 pt-2">
            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                <span class="text-[10px] font-black text-slate-400 uppercase block">Total Bulan</span>
                <span class="text-sm font-black text-slate-800">{{ formatIDR(summary.total_bulan || 0) }}</span>
            </div>
            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                <span class="text-[10px] font-black text-slate-400 uppercase block">Hari Tercatat</span>
                <span class="text-sm font-black text-indigo-700">{{ summary.hari_tercatat || 0 }} hari</span>
            </div>
            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                <span class="text-[10px] font-black text-slate-400 uppercase block">Rata-Rata Harian</span>
                <span class="text-sm font-black text-slate-800">{{ formatIDR(summary.rata_rata_harian || 0) }}</span>
            </div>
            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                <span class="text-[10px] font-black text-slate-400 uppercase block">Hari Terboros</span>
                <span class="text-sm font-black text-rose-600">{{ hariTerborosText }}</span>
            </div>
        </div>
    </section>
</template>
