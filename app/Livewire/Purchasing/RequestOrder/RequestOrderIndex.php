<?php

namespace App\Livewire\Purchasing\RequestOrder;

use App\Models\HRD\Subsidiary;
use App\Models\Purchasing\RequestOrder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Data Request Order')]
class RequestOrderIndex extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $subsidiary_id = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSubsidiaryId(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'subsidiary_id']);
        $this->resetPage();
    }

    public function render()
    {
        $user = Auth::user();
        $query = RequestOrder::with(['subsidiary', 'items']);

        if (!$user->hasRole('super-admin')) {
            $allowedSubsidiaryIds = $user->roles()
                ->with('subsidiaries')
                ->get()
                ->pluck('subsidiaries')
                ->flatten()
                ->pluck('id')
                ->unique()
                ->toArray();

            $query->whereIn('subsidiary_id', $allowedSubsidiaryIds);
            $allSubsidiaries = Subsidiary::whereIn('id', $allowedSubsidiaryIds)->orderBy('name', 'asc')->get();
        } else {
            $allSubsidiaries = Subsidiary::orderBy('name', 'asc')->get();
        }

        $orders = $query
            ->when($this->subsidiary_id, fn($q) => $q->where('subsidiary_id', $this->subsidiary_id))
            ->when($this->search, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('request_number', 'like', '%' . $this->search . '%')
                        ->orWhere('division', 'like', '%' . $this->search . '%')
                        ->orWhereHas('items', function ($itemQuery) {
                            $itemQuery->where('item_name', 'like', '%' . $this->search . '%')
                                ->orWhere('po_number', 'like', '%' . $this->search . '%');
                        });
                });
            })
            ->latest()
            ->paginate(10);

        return view('purchasing.request-order.request-order-index', [
            'orders'          => $orders,
            'allSubsidiaries' => $allSubsidiaries,
        ]);
    }
}