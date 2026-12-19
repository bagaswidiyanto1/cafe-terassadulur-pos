@extends('layouts.admin')

@section('title', 'Laporan')

@section('content')
    <div x-data="reportPage()" class="space-y-4">

        {{-- TOPBAR (tidak ikut print) --}}
        <div class="flex flex-wrap items-center gap-3 no-print">
            <h2 class="text-2xl font-extrabold flex-1">Laporan</h2>
            <button @click="exportCsv()"
                class="px-4 py-2 rounded-xl bg-primary-soft border border-border-strong text-primary font-bold">Ekspor
                CSV</button>
            <button @click="window.print()" class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Cetak / PDF</button>
        </div>

        {{-- JUDUL KHUSUS PRINT (tampil hanya saat cetak) --}}
        <div class="hidden print:block">
            <h1 class="text-2xl font-extrabold">Laporan</h1>
            <p class="text-sm" x-text="periodText"></p>
        </div>

        {{-- FILTER PERIODE --}}
        <div class="flex flex-wrap items-center gap-2 no-print">
            <template x-for="[k, label] in periods" :key="k">
                <button @click="setPeriod(k)" class="px-4 py-2 rounded-full border-2 font-semibold text-sm transition"
                    :class="period === k ? 'border-primary bg-primary-soft text-primary' :
                        'border-border bg-surface text-text-2'"
                    x-text="label"></button>
            </template>
        </div>

        <div class="flex flex-wrap items-center gap-2 no-print" x-show="period === 'c'">
            <input type="date" x-model="from" @change="load()"
                class="border border-border rounded-xl bg-surface-2 px-3 py-2">
            <span>s/d</span>
            <input type="date" x-model="to" @change="load()"
                class="border border-border rounded-xl bg-surface-2 px-3 py-2">
        </div>

        <div class="text-sm text-text-2 no-print" x-show="!loading">
            <b x-text="periodText"></b> · <span x-text="summaryLine"></span>
        </div>

        {{-- TAB (tidak ikut print) --}}
        <div class="flex flex-wrap items-center gap-2 no-print">
            <template x-for="t in tabs" :key="t[0]">
                <button @click="setTab(t[0])" class="px-4 py-2 rounded-full border-2 font-semibold text-sm"
                    :class="tab === t[0] ? 'border-primary bg-primary-soft text-primary' :
                        'border-border bg-surface text-text-2'"
                    x-text="t[1]"></button>
            </template>
        </div>

        <div x-show="loading" class="text-center text-text-3 py-10 no-print">Memuat…</div>

        <div class="bg-surface border border-border rounded-2xl p-4 overflow-auto" x-show="!loading">

            {{-- 1. RINGKASAN --}}
            <div x-show="tab === 'sum'">
                <div class="mb-4" x-html="areaChartHtml"></div>
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-text-2">
                        <tr>
                            <th class="text-left p-3">Tanggal</th>
                            <th class="text-right p-3">Omzet</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="r in data.rows || []" :key="r.label">
                            <tr class="border-b border-border">
                                <td class="p-3" x-text="r.label"></td>
                                <td class="p-3 text-right money" x-text="rp(r.value)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 2. PENJUALAN MENU --}}
            <div x-show="tab === 'mn'">
                <div class="flex flex-wrap gap-2 mb-3">
                    <select x-model="filterCat" class="border border-border rounded-xl bg-surface-2 px-3 py-2">
                        <option value="0">Semua kategori</option>
                        <template x-for="c in data.categories || []" :key="c.id">
                            <option :value="c.id" x-text="c.name"></option>
                        </template>
                    </select>
                    <input placeholder="Cari menu lalu Enter" x-model="search" @change="applyMenuFilters()"
                        class="border border-border rounded-xl bg-surface-2 px-3 py-2">
                    <select x-model="sortBy" @change="applyMenuFilters()"
                        class="border border-border rounded-xl bg-surface-2 px-3 py-2">
                        <option value="q">Urut: Jumlah terjual</option>
                        <option value="v">Urut: Omzet</option>
                        <option value="n">Urut: Nama</option>
                    </select>
                    <select x-model.number="limit" @change="applyMenuFilters()"
                        class="border border-border rounded-xl bg-surface-2 px-3 py-2">
                        <option :value="10">Top 10</option>
                        <option :value="25">Top 25</option>
                        <option :value="50">Top 50</option>
                        <option :value="0">Semua</option>
                    </select>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-text-2">
                        <tr>
                            <th class="text-left p-3">#</th>
                            <th class="text-left p-3">Menu</th>
                            <th class="text-left p-3">Kategori</th>
                            <th class="text-right p-3">Qty</th>
                            <th class="text-right p-3">Omzet</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(r, i) in filteredMenus" :key="r.name">
                            <tr class="border-b border-border">
                                <td class="p-3" x-text="i + 1"></td>
                                <td class="p-3 font-semibold" x-text="r.name"></td>
                                <td class="p-3" x-text="r.category_name"></td>
                                <td class="p-3 text-right n" x-text="r.q"></td>
                                <td class="p-3 text-right money" x-text="rp(r.v)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 3. KATEGORI --}}
            <div x-show="tab === 'ct'">
                <div class="mb-4" x-html="donutChartHtml"></div>
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-text-2">
                        <tr>
                            <th class="text-left p-3">Kategori</th>
                            <th class="text-right p-3">Qty</th>
                            <th class="text-right p-3">Omzet</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="r in data.rows || []" :key="r.label">
                            <tr class="border-b border-border">
                                <td class="p-3 font-semibold" x-text="r.label"></td>
                                <td class="p-3 text-right n" x-text="r.q"></td>
                                <td class="p-3 text-right money" x-text="rp(r.v)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 4. METODE BAYAR --}}
            <div x-show="tab === 'mt'">
                <div class="mb-4" x-html="donutChartHtml"></div>
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-text-2">
                        <tr>
                            <th class="text-left p-3">Metode</th>
                            <th class="text-right p-3">Transaksi</th>
                            <th class="text-right p-3">Omzet</th>
                            <th class="text-right p-3">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="r in data.rows || []" :key="r.label">
                            <tr class="border-b border-border">
                                <td class="p-3 font-semibold" x-text="r.label"></td>
                                <td class="p-3 text-right n" x-text="r.n"></td>
                                <td class="p-3 text-right money" x-text="rp(r.v)"></td>
                                <td class="p-3 text-right" x-text="pct(r.v, totalRowValue)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 5. CREW --}}
            <div x-show="tab === 'cr'">
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-text-2">
                        <tr>
                            <th class="text-left p-3">Crew</th>
                            <th class="text-right p-3">Transaksi</th>
                            <th class="text-right p-3">Omzet diterima</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="r in data.rows || []" :key="r.name">
                            <tr class="border-b border-border">
                                <td class="p-3 font-semibold" x-text="r.name"></td>
                                <td class="p-3 text-right n" x-text="r.n"></td>
                                <td class="p-3 text-right money" x-text="rp(r.v)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- 6. JAM & HARI --}}
            <div x-show="tab === 'jm'">
                <div class="grid gap-3 mb-4" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
                    <div class="bg-surface-2 border border-border rounded-2xl p-4">
                        <div class="text-text-2 text-sm">Jam tersibuk</div>
                        <b class="text-2xl n" x-text="busiestHour + '.00'"></b>
                    </div>
                    <div class="bg-surface-2 border border-border rounded-2xl p-4">
                        <div class="text-text-2 text-sm">Hari tersibuk</div>
                        <b class="text-2xl" x-text="busiestDay"></b>
                    </div>
                </div>
                <div class="overflow-auto" x-html="heatmapHtml"></div>
                <p class="text-sm text-text-2 mt-2">Makin pekat warna, makin banyak transaksi. Arahkan kursor ke kotak
                    untuk melihat angka.</p>
            </div>

            {{-- 7. VOID & TIDAK TERBAYAR --}}
            <div x-show="tab === 'vd'">
                <table class="w-full text-sm">
                    <thead class="bg-surface-2 text-text-2">
                        <tr>
                            <th class="text-left p-3">No</th>
                            <th class="text-left p-3">Waktu</th>
                            <th class="text-left p-3">Nama / Meja</th>
                            <th class="text-right p-3">Total</th>
                            <th class="text-left p-3">Status</th>
                            <th class="text-left p-3">Ditutup oleh</th>
                            <th class="text-left p-3">Alasan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="r in data.rows || []" :key="r.uuid">
                            <tr class="border-b border-border">
                                <td class="p-3 font-semibold" x-text="r.no"></td>
                                <td class="p-3" x-text="fmtDate(r.t)"></td>
                                <td class="p-3" x-text="r.who || '-'"></td>
                                <td class="p-3 text-right money" x-text="rp(r.total)"></td>
                                <td class="p-3" x-text="r.status === 'void' ? 'Void' : 'Tidak Terbayar'"></td>
                                <td class="p-3" x-text="r.by"></td>
                                <td class="p-3" x-text="r.reason"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

        </div>

        <div x-show="loading" class="text-center text-text-3 py-10">Memuat…</div>
    </div>
@endsection
