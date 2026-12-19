@extends('layouts.admin')

@section('title', 'Bill Terbuka')

@section('content')
    <div class="space-y-4">

        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Bill Terbuka</h2>
            <span class="text-sm text-text-2">{{ $bills->count() }} bill · {{ rupiah($totalOpen) }}</span>
            <a href="{{ route('kasir') }}" target="_blank"
                class="px-4 py-2 rounded-xl bg-primary-soft border border-border-strong text-primary font-bold">
                Buka di Layar Kasir ↗
            </a>
        </div>

        @if ($bills->isEmpty())
            <div class="bg-surface border border-border rounded-2xl p-10 text-center text-text-3">
                <h3 class="text-lg font-bold mb-1 text-text">Tidak ada bill terbuka</h3>
                Semua sudah lunas.
            </div>
        @else
            <div class="grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(320px,1fr))">
                @foreach ($bills as $o)
                    @php
                        $minutes = (int) floor((time() - $o->created_at->timestamp) / 60);
                        $border = $minutes > 60 ? 'var(--bad)' : ($minutes > 30 ? 'var(--wn)' : 'var(--bs)');
                    @endphp
                    <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm"
                        style="border-left:6px solid {{ $border }}">
                        <div class="flex items-center gap-2">
                            <b class="text-2xl n">{{ $o->number }}</b>
                            <span
                                class="inline-flex rounded-full px-2 py-1 text-xs font-bold
              {{ $minutes > 60 ? 'bg-bad-soft text-bad' : ($minutes > 30 ? 'bg-warn-soft text-warn' : 'bg-surface-2 text-text-2') }}">
                                ⏱ {{ $minutes }} menit
                            </span>
                            <span class="flex-1"></span>
                            <b class="money text-lg">{{ rupiah($o->total) }}</b>
                        </div>
                        <div class="mt-1">
                            <b>{{ $o->customer_name ?: '-' }}</b>
                            <span class="text-sm text-text-2">· {{ $o->type }}</span>
                        </div>
                        <div class="text-sm text-text-2 mb-2">
                            {{ $o->items->map(fn($i) => $i->qty . '× ' . $i->name)->join(', ') }}
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" onclick="openDetail('{{ $o->uuid }}')"
                                class="px-3 py-2 rounded-xl bg-primary-soft border border-border-strong text-primary font-semibold text-sm">
                                Lihat
                            </button>
                            <button type="button" onclick="openAct('{{ $o->uuid }}', 'uncollectible')"
                                class="px-3 py-2 rounded-xl border border-border text-bad font-semibold text-sm">
                                Tidak Terbayar
                            </button>
                            <button type="button" onclick="openAct('{{ $o->uuid }}', 'void')"
                                class="px-3 py-2 rounded-xl border border-border text-bad font-semibold text-sm">
                                Void
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Modal detail & aksi sama seperti di orders/index.blade.php --}}
    @include('admin.orders._detail-modal')
    @include('admin.orders._act-modal')
@endsection

@push('scripts')
    @include('admin.orders._scripts')
@endpush
