import Alpine from "alpinejs";
import TomSelect from "tom-select";
import "tom-select/dist/css/tom-select.css";
import Swal from "sweetalert2";

window.Alpine = Alpine;
window.TomSelect = TomSelect;
window.Swal = Swal;

/* =========================================================
   1) DAFTARKAN KOMPONEN ALPINE DULU (sebelum start)
   ========================================================= */
Alpine.data("reportPage", () => ({
    loading: true,
    tab: "sum",
    period: "7",
    from: "",
    to: "",
    periodText: "",
    summaryLine: "",
    data: {},
    search: "",
    filterCat: 0,
    sortBy: "q",
    limit: 10,
    tabs: [
        ["sum", "Ringkasan"],
        ["mn", "Penjualan Menu"],
        ["ct", "Kategori"],
        ["mt", "Metode Bayar"],
        ["cr", "Crew"],
        ["jm", "Jam & Hari"],
        ["vd", "Void & Tidak Terbayar"],
    ],
    periods: [
        ["1", "Hari ini"],
        ["2", "2 Hari"],
        ["3", "3 Hari"],
        ["4", "4 Hari"],
        ["5", "5 Hari"],
        ["6", "6 Hari"],
        ["7", "7 Hari"],
        ["30", "Sebulan"],
        ["90", "3 Bulan"],
        ["180", "6 Bulan"],
        ["365", "Setahun"],
        ["c", "Kustom"],
    ],

    init() {
        this.load();
    },
    setPeriod(k) {
        this.period = k;
        if (k !== "c") this.load();
    },
    setTab(t) {
        this.tab = t;
        this.load();
    },

    get filteredMenus() {
        let arr = (this.data.rows || []).slice();
        if (this.filterCat && +this.filterCat !== 0)
            arr = arr.filter((r) => r.category === +this.filterCat);
        if (this.search)
            arr = arr.filter((r) =>
                r.name.toLowerCase().includes(this.search.toLowerCase()),
            );
        if (this.sortBy === "q") arr.sort((a, b) => b.q - a.q);
        else if (this.sortBy === "v") arr.sort((a, b) => b.v - a.v);
        else arr.sort((a, b) => a.name.localeCompare(b.name));
        if (this.limit) arr = arr.slice(0, this.limit);
        return arr;
    },
    get totalRowValue() {
        return (this.data.rows || []).reduce((s, r) => s + (r.v || 0), 0);
    },
    get busiestHour() {
        const h = this.data.hourly || [];
        return h.indexOf(Math.max(...h));
    },
    get busiestDay() {
        const d = this.data.daily || [];
        const names = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
        return names[d.indexOf(Math.max(...d))] ?? "-";
    },
    get areaChartHtml() {
        return this.drawArea(this.data.series || []);
    },
    get donutChartHtml() {
        const rows = (this.data.rows || []).map((r) => ({
            label: r.label,
            value: r.v,
            color: r.color || "#D2823D",
        }));
        return this.drawDonut(rows);
    },
    get heatmapHtml() {
        return this.drawHeatmap(this.data.heatmap || []);
    },

    pct(v, t) {
        return t ? ((v / t) * 100).toFixed(1) + "%" : "0%";
    },
    rp(n) {
        return "Rp " + Math.round(n || 0).toLocaleString("id-ID");
    },
    fmtDate(ms) {
        return new Date(ms).toLocaleString("id-ID", {
            day: "2-digit",
            month: "short",
            hour: "2-digit",
            minute: "2-digit",
        });
    },

    drawArea(points) {
        const w = 760,
            h = 230;
        const max = Math.max(1, ...points.map((p) => p.value));
        const n = Math.max(1, points.length - 1);

        // Jarak kiri rapat seperti gambar ke-2, tapi tetap muat "917 rb"
        const left = 62;
        const right = 18;
        const top = 14;
        const bottom = 30;

        const coords = points.map((p, i) => [
            left +
                (n > 0 ? (i / n) * (w - left - right) : (w - left - right) / 2),
            top + (h - top - bottom) - (p.value / max) * (h - top - bottom),
        ]);
        const poly = coords.map((c) => c.join(",")).join(" ");
        const area = `M${coords[0][0]},${h - bottom} L${poly.replace(/ /g, " L")} L${coords[coords.length - 1][0]},${h - bottom} Z`;

        let s = `<svg viewBox="0 0 ${w} ${h}" style="width:100%;height:auto" preserveAspectRatio="xMidYMid meet">`;

        [0, 0.5, 1].forEach((f) => {
            const y = top + (h - top - bottom) - f * (h - top - bottom);
            s += `<line x1="${left}" x2="${w - right}" y1="${y}" y2="${y}" stroke="var(--bd)"/>`;
            // text-anchor end, digeser 6px dari garis agar rapat tapi tidak nempel
            s += `<text x="${left - 6}" y="${y + 4}" text-anchor="end" font-size="13" fill="var(--ts)">${this.rpShort(max * f)}</text>`;
        });

        s += `<path d="${area}" fill="var(--hl)" opacity=".22"/>`;
        s += `<polyline points="${poly}" fill="none" stroke="var(--hl)" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>`;

        points.forEach((p, i) => {
            s += `<circle cx="${coords[i][0]}" cy="${coords[i][1]}" r="5" fill="var(--hl)"><title>${p.label}: ${this.rp(p.value)}</title></circle>`;
            if (i % Math.max(1, Math.ceil(points.length / 7)) === 0) {
                // Clamp posisi label X agar tidak terpotong di tepi kanan/kiri
                const tx = Math.min(w - 28, Math.max(28, coords[i][0]));
                s += `<text x="${tx}" y="${h - 8}" text-anchor="middle" font-size="13" fill="var(--ts)">${p.label}</text>`;
            }
        });

        return s + "</svg>";
    },

    rpShort(n) {
        n = +n || 0;
        if (n === 0) return "0";
        if (n >= 1e9) return (n / 1e9).toFixed(1).replace(".", ",") + " M";
        if (n >= 1e6)
            return (
                (n / 1e6).toFixed(n >= 1e7 ? 0 : 1).replace(".", ",") + " jt"
            );
        if (n >= 1e3) return Math.round(n / 1e3) + " rb";
        return Math.round(n).toString();
    },

    drawDonut(items) {
        const total = Math.max(
            1,
            items.reduce((a, x) => a + x.value, 0),
        );
        const C = 2 * Math.PI * 42;
        let off = 0;
        let s = `<div class="flex items-center gap-4 flex-nowrap"><svg viewBox="0 0 120 120" style="width:150px;height:150px;flex:none;transform:rotate(-90deg)"><circle cx="60" cy="60" r="42" fill="none" stroke="var(--sk)" stroke-width="18"/>`;
        items.forEach((x) => {
            const len = (x.value / total) * C;
            s += `<circle cx="60" cy="60" r="42" fill="none" stroke="${x.color}" stroke-width="18" stroke-dasharray="${len} ${C - len}" stroke-dashoffset="${-off}"><title>${x.label}: ${this.rp(x.value)}</title></circle>`;
            off += len;
        });
        s += `</svg><div class="flex-1 min-w-0">`;
        if (!items.length)
            s += '<div class="text-sm text-text-2">Belum ada data.</div>';
        items.forEach((x) => {
            s += `<div class="flex items-center gap-2 min-h-[34px]"><i class="w-3 h-3 rounded-sm shrink-0" style="background:${x.color}"></i><div class="flex-1 min-w-0"><div class="truncate">${x.label}</div><div class="text-xs text-text-2 money">${this.rp(x.value)}</div></div><b class="n">${Math.round((x.value / total) * 100)}%</b></div>`;
        });
        return s + "</div></div>";
    },

    drawHeatmap(matrix) {
        if (!matrix.length)
            return '<div class="text-text-3 text-center py-6">Belum ada data.</div>';
        const days = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
        const max = Math.max(1, ...matrix.flat());
        const order = [1, 2, 3, 4, 5, 6, 0];
        let s = `<div style="min-width:640px"><div style="display:grid;grid-template-columns:40px repeat(24,1fr);gap:3px;font-size:13px"><span></span>`;
        for (let h = 0; h < 24; h++)
            s += `<span style="text-align:center;color:var(--tc)">${h % 3 === 0 ? h : ""}</span>`;
        order.forEach((d) => {
            s += `<span style="align-self:center;color:var(--ts);font-weight:600">${days[d]}</span>`;
            for (let h = 0; h < 24; h++) {
                const v = matrix[d][h];
                const opacity = v ? 0.15 + (v / max) * 0.85 : 0.07;
                s += `<i title="${days[d]} ${h}.00 · ${v} transaksi" style="height:28px;border-radius:5px;background:var(--pr);opacity:${opacity};display:block"></i>`;
            }
        });
        return s + "</div></div>";
    },

    exportCsv() {
        const rows = this.data.rows || [];
        if (!rows.length) {
            window.Swal?.fire(
                "Tidak ada data",
                "Tidak ada baris untuk diekspor.",
                "info",
            );
            return;
        }
        const keys = Object.keys(rows[0]);
        const csv = [
            keys.join(","),
            ...rows.map((r) =>
                keys
                    .map((k) => `"${String(r[k] ?? "").replace(/"/g, '""')}"`)
                    .join(","),
            ),
        ].join("\n");
        const a = document.createElement("a");
        a.href = URL.createObjectURL(new Blob([csv], { type: "text/csv" }));
        a.download = `laporan-${this.tab}.csv`;
        a.click();
    },

    async load() {
        this.loading = true;
        try {
            const params = new URLSearchParams({
                tab: this.tab,
                period: this.period,
                from: this.from || "",
                to: this.to || "",
            });
            const res = await fetch(`/admin/reports/data?${params}`, {
                headers: {
                    "X-Requested-With": "XMLHttpRequest",
                    Accept: "application/json",
                },
            });
            const json = await res.json();
            this.data = json.data;
            this.periodText = json.data.periodText;
            this.summaryLine = `${json.data.rows?.length || 0} baris`;
        } finally {
            this.loading = false;
        }
    },
}));

/* =========================================================
   2) BARU START ALPINE (setelah semua Alpine.data terdaftar)
   ========================================================= */
Alpine.start();

/* =========================================================
   3) TEMA (vanilla JS, di luar Alpine)
   ========================================================= */
(function () {
    const KEY = "admin_theme";
    const root = document.documentElement;

    const resolve = () => {
        const v = localStorage.getItem(KEY) || "auto";
        return v === "auto"
            ? matchMedia("(prefers-color-scheme:dark)").matches
                ? "dark"
                : "light"
            : v;
    };

    const apply = () => {
        root.dataset.theme = resolve();
        root.classList.toggle("dark", resolve() === "dark");
        const el = document.getElementById("theme-label");
        if (el) {
            el.textContent = {
                auto: "◐ Tema: Otomatis",
                light: "☀ Tema: Terang",
                dark: "☾ Tema: Gelap",
            }[localStorage.getItem(KEY) || "auto"];
        }
    };

    window.toggleTheme = () => {
        const cur = localStorage.getItem(KEY) || "auto";
        const order = ["auto", "light", "dark"];
        localStorage.setItem(KEY, order[(order.indexOf(cur) + 1) % 3]);
        apply();
    };

    apply();
})();
