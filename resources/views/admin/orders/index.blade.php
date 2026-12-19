@extends('layouts.admin')

@section('title', 'Pesanan')

@section('content')
    <div class="space-y-4">

        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Pesanan</h2>
            <select id="filter-status" class="border border-border rounded-xl bg-surface-2 px-3 py-2 no-print">
                <option value="all">Semua status</option>
                <option value="paid">Lunas</option>
                <option value="unpaid">Belum Bayar</option>
                <option value="void">Void</option>
                <option value="uncollectible">Tidak Terbayar</option>
            </select>
        </div>

        <div class="bg-surface border border-border rounded-2xl p-4 overflow-auto">
            <table id="tbl-orders" class="w-full text-left text-sm display" style="width:100%">
                <thead class="bg-surface-2 text-text-2">
                    <tr>
                        <th>#</th>
                        <th>No</th>
                        <th>Waktu</th>
                        <th>Nama / Meja</th>
                        <th class="text-right">Total</th>
                        <th>Bayar</th>
                        <th>Dapur</th>
                        <th>Dibuat</th>
                        <th>Diterima</th>
                        <th></th>
                    </tr>
                </thead>
            </table>
        </div>

        <p class="text-sm text-text-2">
            Pesanan tidak bisa diedit. Koreksi lewat Void atau Tandai Tidak Terbayar (butuh PIN Manager/Owner).
        </p>
    </div>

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
@endsection

@push('styles')
    <style>
        /* DataTables menyesuaikan tema */
        .dataTables_wrapper {
            color: var(--tx);
        }

        .dataTables_wrapper .dataTables_filter input,
        .dataTables_wrapper .dataTables_length select {
            background: var(--sk);
            color: var(--tx);
            border: 1px solid var(--bd);
            border-radius: 10px;
            padding: 4px 8px;
        }

        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter {
            color: var(--ts);
            font-size: 14px;
        }

        table.dataTable tbody tr {
            background: var(--cd);
            color: var(--tx);
            border-color: var(--bd);
        }

        table.dataTable tbody tr:hover {
            background: var(--ps);
        }

        table.dataTable thead th {
            color: var(--ts);
            border-color: var(--bd);
        }

        table.dataTable.no-footer {
            border-bottom: 1px solid var(--bd);
        }
    </style>
@endpush

@push('scripts')
    <script>
        let currentUuid = null;
        let actStatus = 'void';
        const ACT_REASONS = ['Salah input', 'Pelanggan batal', 'Menu habis', 'Komplain kualitas', 'Pelanggan pergi'];
        let chosenReason = '';

        $(function() {
            const table = $('#tbl-orders').DataTable({
                processing: true,
                serverSide: true,
                responsive: true,
                ajax: {
                    url: '{{ route('admin.orders.dt') }}',
                    data: (d) => {
                        d.status = $('#filter-status').val();
                    },
                },
                columns: [{
                        data: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '40px'
                    },
                    {
                        data: 'number',
                        name: 'number'
                    },
                    {
                        data: 'created_at',
                        name: 'created_at'
                    },
                    {
                        data: 'who',
                        name: 'customer_name'
                    },
                    {
                        data: 'total_fmt',
                        name: 'total',
                        className: 'text-right'
                    },
                    {
                        data: 'pay_badge',
                        name: 'payment_status'
                    },
                    {
                        data: 'kitchen',
                        name: 'bar_status'
                    },
                    {
                        data: 'created_by_name',
                        name: 'creator.name'
                    },
                    {
                        data: 'settled_by_name',
                        name: 'settler.name'
                    },
                    {
                        data: 'action',
                        orderable: false,
                        searchable: false,
                        className: 'text-right'
                    },
                ],
                language: window.dtLangId,
                order: [
                    [2, 'desc']
                ],
            });

            $('#filter-status').on('change', () => table.ajax.reload());
        });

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
