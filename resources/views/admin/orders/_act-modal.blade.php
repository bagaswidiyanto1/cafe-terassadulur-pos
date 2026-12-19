 {{-- ===== MODAL AKSI (VOID / TIDAK TERBAYAR) ===== --}}
 <div id="act-modal" class="fixed inset-0 bg-black/60 hidden items-center justify-center z-50 p-4">
     <div class="bg-surface border border-border rounded-3xl p-6 w-full max-w-md text-text">
         <h3 class="text-lg font-extrabold" id="act-title"></h3>
         <p class="text-sm text-text-2 mb-3">Aksi ini tidak bisa dibatalkan dan dicatat di log. Pilih alasan dan masukkan
             PIN Manager/Owner.</p>

         <div class="flex flex-wrap gap-2 mb-3" id="act-reasons"></div>

         <label class="block text-sm font-semibold mb-1">Catatan (opsional)</label>
         <input id="act-note" class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 mb-3">

         <label class="block text-sm font-semibold mb-1">PIN Manager/Owner</label>
         <input id="act-pin" type="password" inputmode="numeric" maxlength="4"
             class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 mb-2">

         <div id="act-error" class="text-sm text-bad min-h-[20px] mb-2"></div>

         <div class="flex gap-2">
             <button class="flex-1 px-4 py-2 rounded-xl border border-border text-text-2"
                 onclick="closeAct()">Batal</button>
             <button class="flex-1 px-4 py-2 rounded-xl bg-bad text-white font-bold" id="act-submit"
                 onclick="submitAct()"></button>
         </div>
     </div>
 </div>
