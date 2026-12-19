// State & aksi layar kasir. Semua data dari API /kasir/api/*
import Swal from "sweetalert2";

const rp = (n) => "Rp " + Math.round(n || 0).toLocaleString("id-ID");

export function kasirApp() {
    return {
        // ===== state =====
        loading: true,
        tab: "order", // order | unpaid | bar
        cats: [],
        menus: [],
        setting: { tax: 0, qris: true, vaon: true, va: "8077" },
        cat: 0,
        q: "",
        cart: [],
        cartOpen: false,
        type: "Dine-in",
        who: "",
        unpaid: [],
        bar: [],
        modal: null, // 'mod' | 'pay' | 'pin' | null
        pin: {
            buf: "",
            fail: 0,
            lockUntil: 0,
            title: "",
            sub: "",
            cb: null,
            ok: null,
        },
        sh: null, // state modifier sheet
        pay: null, // state payment modal
        toastMsg: "",
        toastTimer: null,

        // ===== init =====
        async init() {
            await this.loadCatalog();
            await this.refreshSide();
            setInterval(() => this.refreshSide(), 15000); // refresh tiap 15 detik
        },

        async api(url, method = "GET", body = null) {
            try {
                const { data } = await window.axios({
                    url,
                    method,
                    data: body,
                });
                return data;
            } catch (e) {
                const msg = e.response?.data?.message || "Terjadi kesalahan.";
                this.toast(msg);
                throw e;
            }
        },

        async loadCatalog() {
            const r = await this.api("/kasir/api/catalog");
            this.cats = r.data.cats;
            this.menus = r.data.menus;
            this.setting = r.data.setting;
            this.loading = false;
        },

        async refreshSide() {
            // Ambil keduanya sekaligus, jangan hanya tergantung tab aktif
            const [u, b] = await Promise.all([
                this.api("/kasir/api/unpaid").catch(() => null),
                this.api("/kasir/api/bar").catch(() => null),
            ]);
            if (u) this.unpaid = u.data;
            if (b) this.bar = b.data;
        },

        // ===== util =====
        rp,
        esc(s) {
            return String(s ?? "").replace(
                /[&<>"]/g,
                (c) =>
                    ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[
                        c
                    ],
            );
        },
        toast(m) {
            this.toastMsg = m;
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => (this.toastMsg = ""), 3000);
        },
        ago(ms) {
            const m = Math.floor((Date.now() - ms) / 60000);
            return m < 1
                ? "baru saja"
                : m < 60
                  ? m + " menit"
                  : Math.floor(m / 60) + " jam " + (m % 60) + " menit";
        },

        // ===== menu & keranjang =====
        get filteredMenus() {
            const q = this.q.toLowerCase();
            return this.menus.filter(
                (m) =>
                    (!this.cat || m.cat === this.cat) &&
                    m.name.toLowerCase().includes(q),
            );
        },
        get menuCount() {
            const c = {};
            this.cart.forEach((i) => (c[i.mid] = (c[i.mid] || 0) + i.q));
            return c;
        },
        get subtotal() {
            return this.cart.reduce(
                (a, i) =>
                    a +
                    (i.p + (i.mods?.reduce((x, m) => x + (m.p || 0), 0) || 0)) *
                        i.q,
                0,
            );
        },
        get taxAmount() {
            return Math.round((this.subtotal * (this.setting.tax || 0)) / 100);
        },
        get total() {
            return this.subtotal + this.taxAmount;
        },

        tapMenu(m) {
            if (!m.on) return this.toast("Menu ini sedang habis");
            if (!m.mods?.length) return this.putItem(m, [], "", 1);
            this.sh = {
                m,
                gs: m.mods,
                sel: Object.fromEntries(
                    m.mods.map((g) => [
                        g.id,
                        g.type === "single" && g.req ? [0] : [],
                    ]),
                ),
                q: 1,
                note: "",
            };
            this.modal = "mod";
        },
        pickMod(gid, idx) {
            const g = this.sh.gs.find((x) => x.id === gid);
            const s = this.sh.sel[gid];
            const k = s.indexOf(idx);
            if (g.type === "single") this.sh.sel[gid] = [idx];
            else k < 0 ? s.push(idx) : s.splice(k, 1);
        },
        modValid() {
            return this.sh?.gs.every((g) => !g.req || this.sh.sel[g.id].length);
        },
        modExtra() {
            return this.sh
                ? this.sh.gs.reduce(
                      (a, g) =>
                          a +
                          this.sh.sel[g.id].reduce(
                              (x, i) => x + (g.opts[i].p || 0),
                              0,
                          ),
                      0,
                  )
                : 0;
        },
        addFromModal() {
            const { m, gs, sel, q, note } = this.sh;
            const mods = [];
            gs.forEach((g) =>
                sel[g.id].forEach((i) =>
                    mods.push({ n: g.opts[i].n, p: g.opts[i].p || 0 }),
                ),
            );
            this.putItem(m, mods, note, q);
            this.modal = null;
            this.sh = null;
        },
        putItem(m, mods, note, q) {
            const key =
                m.id +
                "|" +
                mods.map((x) => x.n).join(",") +
                "|" +
                (note || "");
            const found = this.cart.find((i) => i.k === key);
            if (found) found.q += q;
            else
                this.cart.push({
                    k: key,
                    mid: m.id,
                    n: m.name,
                    p: m.price,
                    mods,
                    note,
                    q,
                });
        },
        qty(i, d) {
            i.q += d;
            if (i.q < 1) this.cart.splice(this.cart.indexOf(i), 1);
        },
        clearCart() {
            Swal.fire({
                title: "Hapus semua item?",
                text: "Semua pesanan di keranjang akan dihapus.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Ya, hapus",
                cancelButtonText: "Batal",
            }).then((r) => {
                if (r.isConfirmed) this.cart = [];
            });
        },

        // ===== simpan order =====
        openPin(title, sub, cb, needRoles = null) {
            this.pin = {
                buf: "",
                fail: 0,
                lockUntil: 0,
                title,
                sub,
                cb,
                ok: null,
                needRoles,
            };
            this.modal = "pin";
        },
        pinPad(d) {
            if (Date.now() < this.pin.lockUntil || this.pin.buf.length >= 4)
                return;
            this.pin.buf += d;
            if (this.pin.buf.length === 4) this.verifyPin();
        },
        pinBack() {
            this.pin.buf = this.pin.buf.slice(0, -1);
        },
        async verifyPin() {
            try {
                const r = await this.api("/kasir/api/pin/verify", "POST", {
                    pin: this.pin.buf,
                });
                if (
                    this.pin.needRoles &&
                    !this.pin.needRoles.includes(r.data.role)
                ) {
                    throw {
                        response: {
                            data: { message: "PIN ini tidak punya izin." },
                        },
                    };
                }
                this.pin.ok = r.data;
                this.lastPin = this.pin.buf;
            } catch (e) {
                this.pin.buf = "";
                this.pin.fail++;
                if (this.pin.fail >= 5) {
                    this.pin.lockUntil = Date.now() + 60000;
                    this.pin.fail = 0;
                    this.toast("Terlalu banyak salah. Tunggu 60 detik.");
                }
            }
        },

        pinConfirm() {
            const cb = this.pin?.cb;
            const u = this.pin?.ok;
            this.modal = null;
            this.pin = {
                buf: "",
                fail: 0,
                lockUntil: 0,
                title: "",
                sub: "",
                cb: null,
                ok: null,
            };
            if (typeof cb === "function") cb(u);
        },

        pinCancel() {
            this.modal = null;
            this.pin = {
                buf: "",
                fail: 0,
                lockUntil: 0,
                title: "",
                sub: "",
                cb: null,
                ok: null,
            };
        },

        async saveOrder(payNow) {
            const who = this.who.trim();
            if (!this.cart.length) return;
            if (!payNow && !who)
                return this.toast("Isi nama atau meja dulu untuk bayar nanti.");

            this.openPin(
                "PIN pembuat order",
                "Order akan dikirim atas nama ini",
                async () => {
                    const payload = {
                        type: this.type,
                        who,
                        pin: this.lastPin,
                        items: this.cart.map((i) => ({
                            name: i.n,
                            price: i.p,
                            qty: i.q,
                            note: i.note || "",
                            mods: i.mods || [],
                        })),
                    };

                    try {
                        const r = await this.api(
                            payNow
                                ? "/kasir/api/orders/now"
                                : "/kasir/api/orders",
                            "POST",
                            payload,
                        );

                        if (!payNow) {
                            this.toast(`Order ${r.data.no} dikirim ke bar.`);
                            // Langsung tambahkan ke daftar unpaid agar tab Belum Bayar terisi
                            this.unpaid = [
                                ...this.unpaid,
                                {
                                    uuid: r.data.uuid,
                                    no: r.data.no,
                                    t: Date.now(),
                                    who,
                                    type: this.type,
                                    total: r.data.total,
                                    items: this.cart.map((i) => ({
                                        q: i.q,
                                        n: i.n,
                                    })),
                                },
                            ];
                            this.toast(`Order ${r.data.no} dikirim ke bar.`);
                            this.cart = [];
                            this.who = "";
                            this.cartOpen = false;
                            document.body.classList.remove("no-scroll");
                            this.tab = "unpaid";
                            await this.refreshSide();
                        } else {
                            this.pay = {
                                order: {
                                    uuid: r.data.uuid,
                                    no: r.data.no,
                                    total: r.data.total,
                                    items: r.data.items,
                                    who,
                                },
                                m: "tunai",
                                rec: "",
                                qr: false,
                                va: false,
                                rnd: String(
                                    Math.floor(Math.random() * 1e11),
                                ).padStart(11, "0"),
                            };
                            this.modal = "pay";
                        }
                    } catch (e) {
                        /* toast sudah dari api() */
                    }
                },
            );
        },

        openPayFor(o) {
            this.openPin(
                "PIN penerima pembayaran",
                "Pembayaran diterima oleh orang ini",
                () => {
                    this.pay = {
                        order: {
                            uuid: o.uuid,
                            no: o.no,
                            total: o.total,
                            items: o.items,
                            who: o.who,
                        },
                        m: "tunai",
                        rec: "",
                        qr: false,
                        va: false,
                        rnd: String(Math.floor(Math.random() * 1e11)).padStart(
                            11,
                            "0",
                        ),
                    };
                    this.modal = "pay";
                },
                ["kasir", "manager", "owner", "operator"],
            );
        },

        async paySubmit() {
            const p = this.pay;
            const body = { method: p.m, pin: this.lastPin };
            if (p.m === "tunai") body.cash = +p.rec || 0;
            try {
                const r = await this.api(
                    `/kasir/api/orders/${p.order.uuid}/pay`,
                    "POST",
                    body,
                );
                this.modal = null;
                Swal.fire({
                    icon: "success",
                    title: p.order.no,
                    html: `<b>Pembayaran lunas</b><br>${
                        p.m === "tunai"
                            ? `Kembalian <b>${this.rp(r.data.change)}</b><br>`
                            : ""
                    }Diterima oleh ${this.esc(r.data.by)}`,
                    confirmButtonText: "Order Baru",
                }).then(async () => {
                    this.pay = null;
                    this.cart = [];
                    this.who = "";
                    this.cartOpen = false;
                    document.body.classList.remove("no-scroll");
                    await this.refreshSide();
                });
            } catch (e) {
                /* toast */
            }
        },
        payMethod(m) {
            this.pay.m = m;
        },
        payQuick(n) {
            this.pay.rec = n;
        },
        payChange() {
            const p = this.pay;
            const rec = +p.rec || 0;
            const d = rec - p.order.total;
            return rec
                ? d >= 0
                    ? this.rp(d)
                    : "Uang kurang " + this.rp(-d)
                : "–";
        },

        // ===== bar =====
        async advanceBar(o) {
            const r = await this.api(`/kasir/api/orders/${o.uuid}/bar`, "POST");
            o.st = r.data.st;
            if (o.st === "done") o.t_done = Date.now();
        },

        // ===== helpers utk UI =====
        statusLabel(st) {
            return { new: "Baru", proc: "Diproses", done: "Selesai" }[st];
        },
        statusColor(st) {
            return { new: "in", proc: "wn", done: "okp" }[st];
        },
        payLabel(p) {
            return p === "paid" ? "Lunas" : "Belum Bayar";
        },
        payColor(p) {
            return p === "paid" ? "sol" : "sw";
        },
        minutesAgo(ms) {
            return Math.floor((Date.now() - ms) / 60000);
        },
    };
}
