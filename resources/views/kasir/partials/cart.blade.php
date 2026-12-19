{{-- Isi keranjang: dipakai di aside (desktop) & bottom sheet (mobile) --}}
<div class="row" style="margin-bottom:6px">
    <button class="b g" style="color:var(--bad)" x-show="cart.length" @click="clearCart()">Hapus Semua</button>
</div>

<div class="seg">
    <button class="b" :class="type === 'Dine-in' ? 'p' : 'g'" @click="type='Dine-in'">Dine-in</button>
    <button class="b" :class="type === 'Takeaway' ? 'p' : 'g'" @click="type='Takeaway'">Takeaway</button>
</div>

<input class="fld" placeholder="Nama atau meja (wajib untuk bayar nanti)" x-model="who">

<div class="list">
    <template x-if="!cart.length">
        <div class="em">Belum ada pesanan<br>Tap menu untuk mulai.</div>
    </template>
    <template x-for="(i, x) in cart" :key="i.k">
        <div class="it">
            <div class="row">
                <b class="sp" x-text="i.n"></b>
                <b class="money" x-text="rp((i.p + (i.mods?.reduce((a,m)=>a+(m.p||0),0)||0)) * i.q)"></b>
            </div>
            <div class="sm" x-show="i.mods?.length" x-text="i.mods?.map(m=>m.n).join(', ')"></div>
            <div class="sm" x-show="i.note"><i x-text="i.note"></i></div>
            <div class="st" style="margin-top:6px">
                <button @click="qty(i, -1)" x-text="i.q===1?'🗑':'−'"></button>
                <span class="n" x-text="i.q"></span>
                <button @click="qty(i, 1)">+</button>
            </div>
        </div>
    </template>
</div>

<div class="row sm" x-show="setting.tax>0">
    <span class="sp">Pajak <span x-text="setting.tax"></span>%</span>
    <span class="money" x-text="rp(taxAmount)"></span>
</div>
<div class="row">
    <span class="sp">Total</span>
    <span class="tot money" x-text="rp(total)"></span>
</div>

<button class="b p xl" style="width:100%" :disabled="!cart.length" @click="saveOrder(true)">
    Bayar Sekarang · <span x-text="rp(total)"></span>
</button>
<button class="b s lg" style="width:100%;margin-top:10px" :disabled="!cart.length || !who.trim()"
    @click="saveOrder(false)">
    Simpan (Bayar Nanti)
</button>
<div class="sm" style="margin-top:6px" x-show="cart.length && !who.trim()">
    Isi nama atau meja dulu untuk bayar nanti.
</div>
