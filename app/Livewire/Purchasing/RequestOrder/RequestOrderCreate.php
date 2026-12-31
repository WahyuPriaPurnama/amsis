<?php

namespace App\Livewire\Purchasing\RequestOrder;

use App\Models\HRD\Subsidiary;
use App\Models\Purchasing\RequestOrder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Buat Request Order')]
class RequestOrderCreate extends Component
{
    use WithFileUploads;

    // Header Form Fields
    public $subsidiary_id = '';
    public $division = '';
    public $request_date;
    public $request_number = '';
    public $purpose = '';
    public $attachment;

    // Dynamic Items Form
    public $items = [];

    public function mount()
    {
        $this->request_date = date('Y-m-d');

        $this->items = [
            [
                'item_name' => '',
                'quantity'  => 1,
                'unit'      => '',
                'remark'    => '',
            ]
        ];

        $firstSub = $this->getAllowedSubsidiaries()->first();
        if ($firstSub) {
            $this->subsidiary_id = $firstSub->id;
            $this->generateRequestNumber();
        }
    }

    public function updatedSubsidiaryId()
    {
        $this->generateRequestNumber();
    }

    public function updatedRequestDate()
    {
        $this->generateRequestNumber();
    }

    public function generateRequestNumber()
    {
        if (!$this->request_date || !$this->subsidiary_id) {
            $this->request_number = '';
            return;
        }

        $yearMonth = Carbon::parse($this->request_date)->format('Ym');
        $prefix = "{$yearMonth}/";

        $lastOrder = RequestOrder::where('subsidiary_id', $this->subsidiary_id)
            ->where('request_number', 'like', $prefix . '%')
            ->orderByRaw('CAST(SUBSTRING_INDEX(request_number, "/", -1) AS UNSIGNED) DESC')
            ->first();

        if ($lastOrder) {
            $parts = explode('/', $lastOrder->request_number);
            $lastNum = (int) end($parts);
            $nextNum = sprintf('%03d', $lastNum + 1);
        } else {
            $nextNum = '001';
        }

        $this->request_number = $prefix . $nextNum;
    }

    public function addItem()
    {
        $this->items[] = [
            'item_name' => '',
            'quantity'  => 1,
            'unit'      => '',
            'remark'    => '',
        ];
    }

    public function removeItem($index)
    {
        if (count($this->items) > 1) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        }
    }

    protected function rules()
    {
        $allowedIds = $this->getAllowedSubsidiaries()->pluck('id')->toArray();
        return [
            'subsidiary_id' => ['required', 'exists:subsidiaries,id', Rule::in($allowedIds)],
            'division'           => 'required|string|max:255',
            'request_date'       => 'required|date',
            'request_number'     => [
                'required',
                'string',
                'max:100',
                Rule::unique('request_orders', 'request_number')->where(function ($query) {
                    return $query->where('subsidiary_id', $this->subsidiary_id);
                }),
            ],
            'purpose'            => 'nullable|string',
            'attachment'         => 'nullable|mimes:jpg,jpeg,png,pdf|max:2048',

            'items'              => 'required|array|min:1',
            'items.*.item_name'  => 'required|string|max:255',
            'items.*.quantity'   => 'required|numeric|min:1',
            'items.*.unit'       => 'required|string|max:50',
            'items.*.remark'     => 'nullable|string|max:255',
        ];
    }

    protected $messages = [
        'subsidiary_id.required'     => 'Pilih Plant!',
        'division.required'          => 'Divisi wajib diisi!',
        'request_date.required'      => 'Tanggal wajib diisi!',
        'request_number.required'    => 'Nomor RO wajib diisi!',
        'items.*.item_name.required' => 'Wajib!',
        'items.*.quantity.required'  => 'Min 1!',
        'items.*.unit.required'      => 'Wajib!',
    ];

    public function save()
    {
        $validatedData = $this->validate();

        // Menyimpan file fisik ke storage/app/public/request-orders 
        // dan hanya memfungsikan nama filenya (misal: "xyz123.pdf") untuk disimpan di database
        if ($this->attachment) {
            $path = $this->attachment->store('request-orders', 'public');
            $validatedData['attachment'] = basename($path);
        } else {
            $validatedData['attachment'] = null;
        }

        $order = RequestOrder::create([
            'subsidiary_id'  => $validatedData['subsidiary_id'],
            'requested_by'   => auth()->id(),
            'division'       => $validatedData['division'],
            'request_date'   => $validatedData['request_date'],
            'request_number' => $validatedData['request_number'],
            'purpose'        => $validatedData['purpose'] ?? null,
            'attachment'     => $validatedData['attachment'], // Menyimpan nama file saja di DB
            'status'         => 'pending',
        ]);

        foreach ($this->items as $item) {
            $order->items()->create([
                'item_name' => $item['item_name'],
                'quantity'  => $item['quantity'],
                'unit'      => $item['unit'],
                'remark'    => $item['remark'] ?? null,
            ]);
        }

        session()->flash('success', 'Request Order berhasil dibuat.');

        return $this->redirectRoute('request-order.index', navigate: true);
    }

    // Tambahkan helper method di dalam class RequestOrderCreate
    protected function getAllowedSubsidiaries()
    {
        $user = auth()->user();

        if ($user->hasRole('super-admin')) {
            return Subsidiary::orderBy('name', 'asc')->get();
        }

        $allowedSubsidiaryIds = $user->roles()
            ->with('subsidiaries')
            ->get()
            ->pluck('subsidiaries')
            ->flatten()
            ->pluck('id')
            ->unique()
            ->toArray();

        return Subsidiary::whereIn('id', $allowedSubsidiaryIds)
            ->orderBy('name', 'asc')
            ->get();
    }

    public function render()
    {
        return view('purchasing.request-order.request-order-create', [
            'subsidiaries' => $this->getAllowedSubsidiaries(),
        ]);
    }
}
