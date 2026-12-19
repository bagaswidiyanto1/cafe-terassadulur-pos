@push('scripts')
    <script>
        let currentUuid = null;
        let actStatus = 'void';
        const ACT_REASONS = ['Salah input', 'Pelanggan batal', 'Menu habis', 'Komplain kualitas', 'Pelanggan pergi'];
        let chosenReason = '';



        async function openDetail(uuid) {
            currentUuid = uuid;
            const res = await fetch(`/admin/orders/${uuid}`, {
                headers: {
                    Accept: 'application/json'
                }
            });
            const {
                data: o
            } = await res.json();

            $('#dt-title').text(o.no);
            $('#dt-pay').text(payLabel(o.payment_status)).attr('class',
                'inline-flex rounded-full px-2 py-1 text-xs font-bold ' + payClass(o.payment_status));
            $('#dt-kitchen').text(kitLabel(o.bar_status)).attr('class',
                'inline-flex rounded-full px-2 py-1 text-xs font-bold ' + kitClass(o.bar_status));
            $('#dt-sub').text(`${o.who || '-'} · ${o.type} · ${new Date(o.t).toLocaleString('id-ID')}`);

            $('#dt-items').html((o.items || []).map(i => {
                const mods = (i.mods || []).map(m => m.n).join(', ');
                return `<div class="flex items-start gap-2 border-b border-border py-2">
      <div class="flex-1">
        <b>${i.q}× ${esc(i.n)}</b>
        ${mods ? `<div class="text-xs text-text-2">${esc(mods)}</div>` : ''}
        ${i.note ? `<div class="text-xs text-text-2"><i>${esc(i.note)}</i></div>` : ''}
      </div>
      <b class="money">${rp(i.line_total)}</b>
    </div>`;
            }).join(''));

            $('#dt-total').text(rp(o.total));

            const audit = [
                `Dibuat oleh (created_by): <b>${esc(o.created_by || '-')}</b>`,
                `Diterima oleh (settled_by): <b>${esc(o.settled_by || '-')}</b>`,
                `Metode: <b>${o.payment_method ? ({ tunai: 'Tunai', qris: 'QRIS', va: 'VA BCA' }[o.payment_method] || '-') : '-'}</b>` +
                (o.payment_method === 'tunai' && o.cash_received != null ?
                    ` · diterima ${rp(o.cash_received)} · kembalian ${rp(o.change_amount)}` : ''),
                `Dibayar: ${o.settled_at ? new Date(o.settled_at).toLocaleString('id-ID') : '-'} · Selesai di bar: ${o.done_at ? new Date(o.done_at).toLocaleString('id-ID') : '-'}`,
            ];
            if (['void', 'uncollectible'].includes(o.payment_status)) {
                audit.push(`Ditutup oleh: <b>${esc(o.closed_by || '-')}</b> · Alasan: ${esc(o.close_reason || '-')}`);
            }
            $('#dt-audit').html('<b>Jejak audit</b><br>' + audit.join('<br>'));

            const canVoid = ['unpaid', 'paid'].includes(o.payment_status);
            const canBad = o.payment_status === 'unpaid';
            $('#dt-void').toggle(canVoid).text(o.payment_status === 'paid' ? 'Void / Refund' : 'Void Order');
            $('#dt-bad').toggle(canBad);

            $('#detail-modal').removeClass('hidden').addClass('flex');
        }

        function closeDetail() {
            $('#detail-modal').addClass('hidden').removeClass('flex');
        }

        function openAct(status) {
            actStatus = status;
            chosenReason = '';
            $('#act-title').text(status === 'void' ? 'Void Order' : 'Tandai Tidak Terbayar');
            $('#act-submit').text(status === 'void' ? 'Void Order' : 'Tandai Tidak Terbayar');
            $('#act-note').val('');
            $('#act-pin').val('');
            $('#act-error').text('');
            $('#act-reasons').html(ACT_REASONS.map(r =>
                `<button type="button" class="px-3 py-1 rounded-full border-2 border-border bg-surface text-text-2 text-sm font-semibold" onclick="pickReason('${r}', this)">${r}</button>`
            ).join(''));
            $('#act-modal').removeClass('hidden').addClass('flex');
        }

        function pickReason(r, el) {
            chosenReason = r;
            $('#act-reasons button').removeClass('border-primary bg-primary-soft text-primary')
                .addClass('border-border bg-surface text-text-2');
            $(el).removeClass('border-border bg-surface text-text-2')
                .addClass('border-primary bg-primary-soft text-primary');
        }

        function closeAct() {
            $('#act-modal').addClass('hidden').removeClass('flex');
        }

        async function submitAct() {
            const note = $('#act-note').val().trim();
            const pin = $('#act-pin').val().trim();
            if (!chosenReason) return $('#act-error').text('Pilih alasan dulu.');
            if (!/^\d{4}$/.test(pin)) return $('#act-error').text('PIN harus 4 angka.');

            const reason = chosenReason + (note ? ' — ' + note : '');
            try {
                const res = await fetch(`/admin/orders/${currentUuid}/close`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({
                        status: actStatus,
                        reason,
                        pin
                    }),
                });
                const json = await res.json();
                if (!json.ok) return $('#act-error').text(json.message || 'Gagal.');

                closeAct();
                closeDetail();
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: actStatus === 'void' ? 'Order di-void.' : 'Order ditandai tidak terbayar.'
                });
                $('#tbl-orders').DataTable().ajax.reload();
            } catch (e) {
                $('#act-error').text('Terjadi kesalahan.');
            }
        }

        const esc = (s) => String(s ?? '').replace(/[&<>"]/g, c => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;'
        } [c]));
        const rp = (n) => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
        const payLabel = (s) => ({
            paid: 'Lunas',
            unpaid: 'Belum Bayar',
            void: 'Void',
            uncollectible: 'Tidak Terbayar'
        } [s] || '-');
        const payClass = (s) => ({
            paid: 'bg-ok-soft text-ok',
            unpaid: 'bg-warn-soft text-warn',
            void: 'bg-bad-soft text-bad',
            uncollectible: 'bg-surface-2 text-text-2'
        } [s] || 'bg-surface-2 text-text-2');
        const kitLabel = (s) => ({
            new: 'Baru',
            proc: 'Diproses',
            done: 'Selesai'
        } [s] || '-');
        const kitClass = (s) => ({
            new: 'bg-info-soft text-info',
            proc: 'bg-warn-soft text-warn',
            done: 'bg-ok-soft text-ok'
        } [s] || 'bg-surface-2 text-text-2');
    </script>
@endpush
