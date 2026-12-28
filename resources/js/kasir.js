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
            setInterval(() => {
                if (!document.hidden && !this.modal) this.refreshSide();
            }, 15000);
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
            if (this.refreshing) return;
            this.refreshing = true;
            try {
                const [u, b] = await Promise.all([
                    this.api("/kasir/api/unpaid").catch(() => null),
                    this.api("/kasir/api/bar").catch(() => null),
                ]);
                if (u) this.unpaid = u.data;
                if (b) this.bar = b.data;
            } finally {
                this.refreshing = false;
            }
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
                    mods.push({
                        id: g.opts[i].id,
                        n: g.opts[i].n,
                        p: g.opts[i].p || 0,
                    }),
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
            if (
                this.pin.busy ||
                Date.now() < this.pin.lockUntil ||
                this.pin.buf.length >= 4
            )
                return;
            this.pin.buf += d;
            if (this.pin.buf.length === 4) this.verifyPin();
        },
        pinKey(e) {
            if (this.modal !== "pin" || e.ctrlKey || e.metaKey || e.altKey)
                return;

            const isDigit = /^[0-9]$/.test(e.key);
            if (!isDigit && !["Backspace", "Escape", "Enter"].includes(e.key))
                return;
            e.preventDefault(); // cegah tombol yang masih fokus ikut terpencet
            if (e.repeat) return;

            if (e.key === "Escape") return this.pinCancel();
            if (this.pin.ok) {
                if (e.key === "Enter") this.pinConfirm();
                return;
            }
            if (isDigit) this.pinPad(e.key);
            else if (e.key === "Backspace") this.pinBack();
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
                    this.toast("PIN ini tidak punya izin.");
                    throw {
                        response: {
                            data: { message: "PIN ini tidak punya izin." },
                        },
                    };
                }
                this.pin.ok = r.data;
                this.lastPin = this.pin.buf;
            } catch (e) {
                // Batas 3x salah diatur server, pesannya sudah ditampilkan api()
                this.pin.buf = "";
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
                            menu_id: i.mid,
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
                                        mods: i.mods || [],
                                        note: i.note || "",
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
                            if (Number(r.data.total) !== this.total) {
                                this.toast(
                                    `Harga sudah berubah. Total terbaru ${this.rp(r.data.total)}.`,
                                );
                                this.loadCatalog();
                            }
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

                            // Order sudah tersimpan di server, kosongkan keranjang
                            this.cart = [];
                            this.who = "";
                            this.cartOpen = false;
                            document.body.classList.remove("no-scroll");
                            this.refreshSide();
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
                : "-";
        },

        // ===== bar =====
        async advanceBar(o) {
            const before = o.st;
            o.st = before === "new" ? "proc" : "done";
            if (o.st === "done") o.t_done = Date.now();
            try {
                await this.api(`/kasir/api/orders/${o.uuid}/bar`, "POST");
            } catch (e) {
                o.st = before;
            }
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
