<!doctype html>
<html lang="id" data-theme="dark" x-data="kasirApp()" x-init="init()" @keydown.window="pinKey($event)">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Kasir · Cafe Terassadulur</title>
    @vite(['resources/css/app.css', 'resources/css/kasir.css', 'resources/js/app.js'])

</head>

<body>
    {{-- ========== HEADER ========== --}}
    <header>
        <b>☕ Cafe Terassadulur · Kasir</b>
        <button class="tab" :class="tab === 'order' ? 'on' : ''" @click="tab='order';refreshSide()">Order</button>
        <button class="tab" :class="tab === 'unpaid' ? 'on' : ''" @click="tab='unpaid';refreshSide()">
            Belum Bayar <span class="pill wn" x-text="unpaid.length"></span>
        </button>
        <button class="tab" :class="tab === 'bar' ? 'on' : ''" @click="tab='bar';refreshSide()">
            Bar <span class="pill in" x-text="bar.filter(o=>o.st!=='done').length"></span>
        </button>
        <button class="tab"
            @click="document.documentElement.dataset.theme = document.documentElement.dataset.theme==='dark'?'light':'dark'">◐
            Tema</button>
    </header>

    <main x-show="!loading">
        {{-- ========== ORDER ========== --}}
        <div class="ord" x-show="tab==='order'">
            <nav class="rail">
                <button class="chip" :class="cat === 0 ? 'on' : ''" @click="cat=0">Semua</button>
                <template x-for="c in cats" :key="c.id">
                    <button class="chip" :class="cat === c.id ? 'on' : ''" @click="cat=c.id" x-text="c.name"></button>
                </template>
            </nav>
            <section class="mn">
                <input placeholder="Cari menu…" x-model="q">
                <div class="grid">
                    <template x-for="m in filteredMenus" :key="m.id">
                        <button class="card" :class="m.on ? '' : 'off'" @click="tapMenu(m)">
                            <span class="cnt" x-show="menuCount[m.id]" x-text="menuCount[m.id]"></span>
                            <h4 x-text="m.name"></h4>
                            <div class="pr money" x-text="rp(m.price)"></div>
                            <span class="pill bd" x-show="!m.on">Habis</span>
                            <div class="sm" x-show="m.on && m.mods?.length">⚙ Pilih opsi</div>
                        </button>
                    </template>
                </div>
            </section>

            {{-- ===== CART KANAN (desktop & tablet) ===== --}}
            <aside class="cart">
                @include('kasir.partials.cart')
            </aside>
        </div>

        {{-- ===== FLOATING CART BAR (mobile) ===== --}}
        <button class="cart-bar" type="button" x-show="tab==='order'" :disabled="!cart.length"
            @click="cartOpen = true; document.body.classList.add('no-scroll')">
            <div class="cb-info">
                <span class="cb-count"
                    x-text="cart.length ? cart.reduce((a,i)=>a+i.q,0) + ' item' : 'Keranjang kosong'"></span>
                <span class="cb-total money" x-text="rp(total)"></span>
            </div>
            <span class="cb-btn" x-text="cart.length ? 'Lihat Pesanan' : 'Pilih Menu'"></span>
        </button>

        {{-- ===== BOTTOM SHEET KERANJANG (mobile) ===== --}}
        <div class="cart-sheet-backdrop" :class="cartOpen ? 'open' : ''" x-cloak x-show="cartOpen"
            @click="cartOpen = false; document.body.classList.remove('no-scroll')"></div>
        <div class="cart-sheet" :class="cartOpen ? 'open' : ''" x-cloak x-show="cartOpen">
            <div class="cs-head">
                <h3>Pesanan</h3>
                <button class="b g" style="min-height:44px"
                    @click="cartOpen = false; document.body.classList.remove('no-scroll')">✕</button>
            </div>
            <div class="cs-body">
                @include('kasir.partials.cart', ['inSheet' => true])
            </div>
        </div>

        {{-- ========== UNPAID ========== --}}
        <div class="wrap" x-show="tab==='unpaid'">
            <template x-if="!unpaid.length">
                <div class="em">
                    <h2>Tidak ada bill terbuka</h2>Semua pesanan sudah lunas.
                </div>
            </template>
            <template x-for="o in unpaid" :key="o.uuid">
                <div class="tk" style="cursor:default"
                    :style="`border-left:8px solid ${minutesAgo(o.t)>60?'var(--bad)':minutesAgo(o.t)>30?'var(--wn)':'var(--bs)'}`">
                    <div class="row">
                        <span class="no n" x-text="o.no"></span>
                        <span class="pill sw">Belum Bayar</span>
                    </div>
                    <h4 style="margin:6px 0"><span x-text="o.who"></span> <span class="sm"
                            x-text="'· ' + o.type"></span></h4>
                    <div class="k-list">
                        <template x-for="(i, idx) in o.items" :key="idx">
                            <div>
                                <div class="k-name"><span x-text="i.q"></span>× <span x-text="i.n"></span></div>
                                <div class="k-mods" x-show="i.mods?.length">
                                    <template x-for="(m, k) in (i.mods || [])" :key="k">
                                        <span class="k-mod" x-text="m.n"></span>
                                    </template>
                                </div>
                                <div class="k-note" x-show="i.note" x-text="'Catatan: ' + i.note"></div>
                            </div>
                        </template>
                    </div>
                    <div class="row" style="margin:10px 0">
                        <span class="pill" :class="minutesAgo(o.t) > 60 ? 'bd' : minutesAgo(o.t) > 30 ? 'wn' : 'in'"
                            x-text="'⏱ ' + ago(o.t)"></span>
                        <b class="money sp" style="text-align:right;font-size:20px" x-text="rp(o.total)"></b>
                    </div>
                    <button class="b p lg" style="width:100%" @click="openPayFor(o)">Bayar</button>
                </div>
            </template>
        </div>

        {{-- ========== BAR ========== --}}
        <div class="kds" x-show="tab==='bar'">
            <template x-for="col in [['new','Baru'],['proc','Diproses'],['done','Selesai']]" :key="col[0]">
                <section>
                    <h2>
                        <span x-text="col[1]"></span>
                        <span class="pill"
                            :class="col[0] === 'new' ? 'in' : col[0] === 'proc' ? 'wn' : 'okp'"
                            x-text="bar.filter(o=>o.st===col[0]).length"></span>
                    </h2>

                    <div class="tk-list">
                        <template x-if="!bar.filter(o=>o.st===col[0]).length">
                            <div class="em" style="padding:24px 8px">Kosong</div>
                        </template>

                        <template x-for="o in bar.filter(o=>o.st===col[0])" :key="o.uuid">
                            <div class="tk" :class="o.st" @click="o.st!=='done' && advanceBar(o)">
                                <div class="row">
                                    <span class="no n" x-text="o.no"></span>
                                    <span class="pill" :class="o.pay === 'paid' ? 'sol' : 'sw'"
                                        x-text="payLabel(o.pay)"></span>
                                    <span class="sp"></span>
                                    <b class="n" style="font-size:18px" x-text="minutesAgo(o.t) + ' mnt'"></b>
                                </div>
                                <div class="sm" style="margin-top:4px">
                                    <span x-text="o.who || '-'"></span> · <span x-text="o.type"></span>
                                </div>

                                <div class="items k-list">
                                    <template x-for="(i, idx) in o.items" :key="idx">
                                        <div>
                                            <div class="k-head">
                                                <div class="k-name"><span x-text="i.q"></span>× <span
                                                        x-text="i.n"></span></div>
                                                <span class="k-price money" x-text="rp(i.p)"></span>
                                            </div>
                                            <template x-for="(m, k) in (i.mods || [])" :key="k">
                                                <div class="k-head k-addon">
                                                    <span class="k-mod" x-text="m.n"></span>
                                                    <span class="k-price" x-show="m.p > 0"
                                                        x-text="'+ ' + rp(m.p)"></span>
                                                </div>
                                            </template>
                                            <div class="k-note" x-show="i.note" x-text="'Catatan: ' + i.note"></div>
                                        </div>
                                    </template>
                                </div>

                                <div class="k-head k-sub" x-show="o.tax > 0">
                                    <span>Pajak</span>
                                    <span class="money" x-text="rp(o.tax)"></span>
                                </div>
                                <div class="k-head k-total">
                                    <span>Total</span>
                                    <span class="money" x-text="rp(o.total)"></span>
                                </div>

                                <div class="b lg" style="margin-top:12px;display:grid;place-items:center"
                                    x-show="o.st !== 'done'" :class="o.st === 'new' ? 'p' : 'ok'"
                                    x-text="o.st==='new'?'Mulai Proses':'Tandai Selesai'"></div>
                            </div>
                        </template>
                    </div>
                </section>
            </template>
        </div>
    </main>

    {{-- ========== LOADING ========== --}}
    <div x-show="loading" class="em">Memuat…</div>

    {{-- ========== MODAL MODIFIER ========== --}}
    <div class="sc" x-show="modal==='mod'" x-cloak>
        <template x-if="sh">
            <div class="md">
                <div class="row">
                    <h3 class="sp" style="margin:0" x-text="sh?.m.name"></h3>
                    <button class="b g" @click="modal=null;sh=null">✕</button>
                </div>
                <template x-for="g in sh?.gs" :key="g.id">
                    <div>
                        <h4 style="margin:16px 0 0">
                            <span x-text="g.name"></span>
                            <span class="pill" :class="g.req ? 'wn' : 'in'"
                                x-text="g.req?'Wajib':'Opsional'"></span>
                        </h4>
                        <template x-for="(o, i) in g.opts" :key="i">
                            <div class="opt" :class="sh.sel[g.id].includes(i) ? 'on' : ''"
                                @click="pickMod(g.id, i)">
                                <span style="font-size:22px"
                                    x-text="g.type==='single' ? (sh.sel[g.id].includes(i)?'◉':'○') : (sh.sel[g.id].includes(i)?'☑':'☐')"></span>
                                <span class="sp" x-text="o.n"></span>
                                <span class="money sm" x-text="o.p ? '+'+rp(o.p) : ''"></span>
                            </div>
                        </template>
                    </div>
                </template>
                <input class="fld" style="margin-top:16px" placeholder="Catatan item (opsional)"
                    x-model="sh.note">
                <div class="row" style="margin-top:16px">
                    <div class="st">
                        <button @click="sh.q = Math.max(1, sh.q-1)">−</button>
                        <span class="n" x-text="sh?.q"></span>
                        <button @click="sh.q++">+</button>
                    </div>
                    <button class="b p lg sp" :disabled="!modValid()" @click="addFromModal()">
                        Tambah ke pesanan · <span x-text="rp((sh.m.price + modExtra()) * sh.q)"></span>
                    </button>
                </div>
                <div class="sm" x-show="!modValid()">Pilih opsi wajib dulu.</div>
            </div>
        </template>
    </div>

    {{-- ========== MODAL PIN ========== --}}
    <div class="sc" x-show="modal==='pin'" x-cloak>
        <div class="md" x-show="pin">

            {{-- Tampilan setelah PIN benar --}}
            <div x-show="pin?.ok">
                <div style="text-align:center">
                    <div :style="`width:72px;height:72px;border-radius:50%;background:${pin?.ok?.color};color:#fff;display:grid;place-items:center;font-size:28px;font-weight:800;margin:0 auto 12px`"
                        x-text="(pin?.ok?.name || '').split(' ').map(x=>x[0]).slice(0,2).join('')"></div>
                    <h2 style="margin:0" x-text="pin?.ok?.name"></h2>
                    <p class="sm" x-text="pin?.sub"></p>
                </div>
                <button class="b p lg" style="width:100%" @click="pinConfirm()">Ya, lanjut</button>
                <button class="b g lg" style="width:100%;margin-top:10px"
                    @click="pin.ok=null; pin.buf=''; lastPin=null">Bukan saya</button>
            </div>

            {{-- Tampilan keypad --}}
            <div x-show="!pin?.ok">
                <h3 style="margin:0;font-size:22px" x-text="pin?.title"></h3>
                <div class="sm" x-text="pin?.sub"></div>
                <div class="dots">
                    <template x-for="i in [0,1,2,3]" :key="i">
                        <i :class="i < (pin?.buf?.length || 0) ? 'f' : ''"></i>
                    </template>
                </div>
                <div class="pad">
                    <template x-for="d in [1,2,3,4,5,6,7,8,9]" :key="d">
                        <button class="key" @click="pinPad(d)" x-text="d"></button>
                    </template>
                    <button class="b g" style="height:80px" @click="pinCancel()">Batal</button>
                    <button class="key" @click="pinPad(0)">0</button>
                    <button class="key" @click="pinBack()">⌫</button>
                </div>
            </div>

        </div>
    </div>

    {{-- ========== MODAL PEMBAYARAN ========== --}}
    <div class="sc" x-show="modal==='pay'" x-cloak>
        <div class="md w" x-show="pay">
            <div class="row">
                <h3 class="sp" style="margin:0">Pembayaran <span x-text="pay?.order.no"></span></h3>
                <button class="b g" @click="modal=null">✕</button>
            </div>
            <div class="sm" x-text="pay?.order.who + ' · ' + pay?.order.items.map(i=>i.q+'× '+i.n).join(', ')">
            </div>
            <div class="row" style="margin:8px 0">
                <span class="sp">Total</span>
                <b class="tot money" x-text="rp(pay?.order.total)"></b>
            </div>
            <div class="seg" style="margin:8px 0">
                <button class="mc" :class="pay?.m === 'tunai' ? 'on' : ''" @click="payMethod('tunai')">💵
                    Tunai</button>
                <button class="mc" :class="pay?.m === 'qris' ? 'on' : ''" x-show="setting.qris"
                    @click="payMethod('qris')">▦ QRIS</button>
                <button class="mc" :class="pay?.m === 'va' ? 'on' : ''" x-show="setting.vaon"
                    @click="payMethod('va')">🏦 VA BCA</button>
            </div>

            {{-- Tunai --}}
            <template x-if="pay?.m==='tunai'">
                <div>
                    <div class="seg" style="margin-bottom:8px">
                        <button class="b s lg" @click="payQuick(pay.order.total)">Uang Pas</button>
                        <button class="b s lg" @click="payQuick(50000)">Rp 50.000</button>
                        <button class="b s lg" @click="payQuick(100000)">Rp 100.000</button>
                    </div>
                    <label class="sm">Uang diterima</label>
                    <input class="fld money" type="number" min="0"
                        style="min-height:64px;font-size:30px;font-weight:800;text-align:right" x-model="pay.rec"
                        placeholder="0">
                    <div class="row" style="margin-top:10px">
                        <span class="sp">Kembalian</span>
                        <b class="money" style="font-size:32px" x-text="payChange()"></b>
                    </div>
                </div>
            </template>

            {{-- QRIS --}}
            <template x-if="pay?.m==='qris'">
                <div style="text-align:center">
                    <div class="qr"
                        style="background:#fff;padding:12px;display:grid;place-items:center;margin:12px auto;border-radius:12px">
                        <div style="font-size:64px">▦</div>
                    </div>
                    <span class="pill" :class="pay.qr ? 'sol' : 'in'"
                        x-text="pay.qr?'✔ Lunas':'⏱ Menunggu pembayaran'"></span>
                    <button class="b s lg" style="width:100%;margin-top:10px" x-show="!pay.qr"
                        @click="pay.qr=true">Simulasikan QRIS masuk</button>
                </div>
            </template>

            {{-- VA --}}
            <template x-if="pay?.m==='va'">
                <div>
                    <div class="md" style="background:var(--sk);box-shadow:none;margin-top:8px;padding:16px">
                        <div class="sm">Nomor Virtual Account BCA</div>
                        <div class="money" style="font-size:28px;font-weight:800;letter-spacing:1px"
                            x-text="setting.va + ' ' + pay.rnd"></div>
                        <button class="b g"
                            @click="navigator.clipboard?.writeText(setting.va + pay.rnd); toast('Nomor VA disalin')">Salin
                            nomor</button>
                        <ol class="sm" style="margin:8px 0 0;padding-left:18px">
                            <li>Buka m-BCA / KlikBCA → Transfer → BCA Virtual Account</li>
                            <li>Masukkan nomor VA di atas</li>
                            <li>Pastikan nominal <span x-text="rp(pay?.order.total)"></span> lalu konfirmasi</li>
                        </ol>
                    </div>
                    <div style="text-align:center;margin-top:10px">
                        <span class="pill" :class="pay.va ? 'sol' : 'in'"
                            x-text="pay.va?'✔ Terverifikasi':'⏱ Menunggu verifikasi'"></span>
                    </div>
                    <button class="b s lg" style="width:100%;margin-top:10px" x-show="!pay.va"
                        @click="pay.va=true">Tandai VA sudah masuk (simulasi)</button>
                </div>
            </template>

            <button class="ok b xl" style="width:100%;margin-top:14px"
                :disabled="(pay?.m === 'tunai' && (+pay.rec || 0) < pay.order.total) || (pay?.m==='qris' && !pay.qr) ||
                (pay?.m==='va' && !pay.va)"
                @click="paySubmit()">Terima Pembayaran</button>
        </div>
    </div>

    {{-- ========== TOAST ========== --}}
    <div id="t" :style="`display:${toastMsg?'block':'none'}`" x-text="toastMsg"></div>
</body>

</html>
