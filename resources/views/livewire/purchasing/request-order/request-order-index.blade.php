<div>
    <div class="container-fluid mt-3">
        <x-card>
            <x-slot:header>
                List Request Order
            </x-slot:header>

            {{-- Action & Filter Bar --}}
            <div class="button-action mb-3 d-flex gap-2 flex-wrap justify-content-between align-items-center">
                <!-- Tombol Buat RO -->
                <div>
                    @can('request-order.create')
                    <x-buttons.create href="{{ route('request-order.create') }}" wire:navigate>
                        Buat RO
                    </x-buttons.create>
                    @endcan
                </div>

                <!-- Filter Plant & Search Reaktif -->
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    {{-- Filter Dropdown Plant --}}
                    <select wire:model.live="subsidiary_id" class="form-select" style="min-width: 180px;">
                        <option value="">-- Semua Plant --</option>
                        @foreach ($allSubsidiaries as $sub)
                        <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                        @endforeach
                    </select>

                    {{-- Input Search --}}
                    <div class="input-group" style="min-width: 250px;">
                        <input type="text"
                            wire:model.live.debounce.300ms="search"
                            class="form-control"
                            placeholder="Cari No. RO / Divisi / Barang...">

                        <span class="input-group-text bg-white" wire:loading wire:target="search, subsidiary_id">
                            <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
                        </span>

                        {{-- Tombol Reset --}}
                        @if ($search || $subsidiary_id)
                        <button type="button" wire:click="resetFilters" class="btn btn-outline-secondary" title="Reset Filter">
                            <i class="bi bi-x-circle"></i>
                        </button>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Tabel Request Order --}}
            <div class="table-responsive">
                <table class="table table-hover display align-middle" style="table-layout: fixed; min-width: 1000px; width: 100%;">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th style="width: 160px;">Plant</th>
                            <th style="width: 140px;">Tanggal</th>
                            <th style="width: 170px;">No. RO</th>
                            <th style="width: 150px;">Realisasi (Qty / %)</th>
                            <th style="width: 140px;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                        @php
                        $totalQtyRequested = $order->items->sum('quantity');
                        $totalQtyReceived = $order->items->sum('qty_received');
                        $percentage = $totalQtyRequested > 0 ? ($totalQtyReceived / $totalQtyRequested) * 100 : 0;

                        $barColor = 'bg-danger';
                        if ($percentage >= 100) {
                        $barColor = 'bg-success';
                        } elseif ($percentage > 0) {
                        $barColor = 'bg-info';
                        }
                        @endphp
                        <tr wire:key="order-row-{{ $order->id }}">
                            <th>{{ $orders->firstItem() + $loop->index }}</th>

                            <td> {{ $order->subsidiary->name ?? '-' }}
                            </td>
                            <td>{{ \Carbon\Carbon::parse($order->date)->format('d-m-Y') }}</td>
                            <td>
                                <div class="mb-2">
                                    <a href="{{ route('request-order.show', $order->id) }}"
                                        class="text-decoration-none fw-bold text-truncate d-block"
                                        wire:navigate>
                                        {{ $order->request_number }}
                                    </a>
                                </div>
                            </td>

                            {{-- REALISASI (QTY / %) --}}
                            <td>
                                <div class="d-flex flex-column">
                                    <div class="d-flex justify-content-between mb-1 small">
                                        <span class="fw-bold text-dark">{{ $totalQtyReceived }} / {{ $totalQtyRequested }}</span>
                                        <span class="text-muted">{{ round($percentage) }}%</span>
                                    </div>
                                    <div class="progress" style="height: 8px;">
                                        <div class="progress-bar {{ $barColor }}"
                                            role="progressbar"
                                            style="width: {{ $percentage }}%"
                                            aria-valuenow="{{ $percentage }}"
                                            aria-valuemin="0"
                                            aria-valuemax="100">
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- STATUS BADGE --}}
                            <td>
                                @switch($order->status)
                                @case('pending')
                                <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split"></i> Menunggu Kep. Divisi</span>
                                @break
                                @case('approved_by_div_head')
                                <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split"></i> Menunggu Manager</span>
                                @break
                                @case('approved_by_manager')
                                <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split"></i> Menunggu Direktur</span>
                                @break
                                @case('approved_by_bod')
                                <span class="badge bg-success">Approved</span>
                                @break
                                @default
                                <span class="badge bg-secondary">{{ $order->status }}</span>
                                @endswitch
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                Tidak ada data Request Order ditemukan.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>

                {{-- Pagination Links --}}
                <div class="mt-3">
                    {{ $orders->links() }}
                </div>
            </div>
        </x-card>
    </div>
</div>