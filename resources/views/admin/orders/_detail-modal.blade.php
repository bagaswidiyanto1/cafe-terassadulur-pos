{{-- ===== MODAL DETAIL ===== --}}
<div id="detail-modal" class="fixed inset-0 bg-black/60 hidden items-center justify-center z-50 p-4"
    onclick="if(event.target===this)closeDetail()">
    <div class="bg-surface border border-border rounded-3xl p-6 w-full max-w-lg max-h-[92vh] overflow-auto text-text">
        <div class="flex items-center gap-2 mb-2">
            <h3 class="text-xl font-extrabold flex-1" id="dt-title">Order</h3>
            <span id="dt-pay" class="inline-flex rounded-full px-2 py-1 text-xs font-bold"></span>
            <span id="dt-kitchen" class="inline-flex rounded-full px-2 py-1 text-xs font-bold"></span>
        </div>
        <p class="text-sm text-text-2" id="dt-sub"></p>
        <div id="dt-items" class="my-3"></div>
        <div class="flex items-center gap-2 mb-3">
            <span class="flex-1">Total</span>
            <b class="money text-2xl" id="dt-total"></b>
        </div>
        <div class="bg-surface-2 rounded-2xl p-4 text-sm leading-7 mb-4" id="dt-audit"></div>
        <div class="flex gap-2">
            <button class="px-4 py-2 rounded-xl border border-border text-text-2" onclick="closeDetail()">Tutup</button>
            <span class="flex-1"></span>
            <button id="dt-bad" class="px-4 py-2 rounded-xl border border-border text-bad hidden"
                onclick="openAct('uncollectible')">Tandai Tidak Terbayar</button>
            <button id="dt-void" class="px-4 py-2 rounded-xl border border-border text-bad hidden"
                onclick="openAct('void')">Void / Refund</button>
        </div>
    </div>
</div>
