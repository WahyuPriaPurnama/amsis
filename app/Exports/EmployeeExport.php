<?php

namespace App\Exports;

use App\Models\HRD\Employee;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class EmployeeExport implements FromQuery, WithHeadings, WithColumnFormatting, WithMapping
{
    private const ROLE_SUBSIDIARY_MAP = [
        'eln-admin'  => 2,
        'eln2-admin' => 3,
        'bofi-admin' => 4,
        'haka-admin' => 5,
        'rmm-admin'  => 6,
    ];

    public function __construct(
        private readonly bool $templateOnly = false
    ) {}

    public function headings(): array
    {
        return [
            'NIP',
            'NAMA',
            'NIK',
            'DIVISI',
            'DEPARTEMEN',
            'SEKSI',
            'POSISI',
            'STATUS PEGAWAI',
            'TANGGAL MASUK',
            'AWAL KONTRAK',
            'AKHIR KONTRAK',
            'TEMPAT LAHIR',
            'TANGGAL LAHIR',
            'L/P',
            'ALAMAT',
            'NO. TELP',
            'EMAIL',
            'PENDIDIKAN TERAKHIR',
            'JURUSAN',
            'TAHUN LULUS',
            'NAMA IBU',
            'NPWP',
            'STATUS PERKAWINAN',
            'JUMLAH ANAK',
            'NAMA KONTAK DARURAT',
            'NOMOR KONTAK DARURAT',
            'HUBUNGAN',
            'PLANT',
        ];
    }

    public function query()
    {
        $columns = [
            'id',
            'nip',
            'nama',
            'nik',
            'divisi',
            'departemen',
            'seksi',
            'posisi',
            'status_peg',
            'tgl_masuk',
            'awal_kontrak',
            'akhir_kontrak',
            'tmpt_lahir',
            'tgl_lahir',
            'jenis_kelamin',
            'alamat',
            'no_telp',
            'email',
            'pend_trkhr',
            'jurusan',
            'thn_lulus',
            'nama_ibu',
            'npwp',
            'status',
            'jml_ank',
            'nama_kd',
            'no_kd',
            'hubungan',
            'subsidiary_id',
        ];

        $query = Employee::query()->select($columns);

        if ($this->templateOnly) {
            return $query->whereRaw('1 = 0');
        }

        $user = Auth::user();
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['super-admin', 'holding-admin'])) {
            return $query;
        }

        $roleNames = $user->getRoleNames();
        $subsidiaryIds = $roleNames
            ->map(fn(string $role) => self::ROLE_SUBSIDIARY_MAP[$role] ?? null)
            ->filter()
            ->unique()
            ->values();

        if ($subsidiaryIds->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('subsidiary_id', $subsidiaryIds);
    }

    public function map($e): array
    {
        return [
            $e->nip,
            $e->nama,
            $e->nik ? "'" . ltrim((string) $e->nik, "'") : null,
            $e->divisi,
            $e->departemen,
            $e->seksi,
            $e->posisi,
            $e->status_peg,
            $e->tgl_masuk,
            $e->awal_kontrak,
            $e->akhir_kontrak,
            $e->tmpt_lahir,
            $e->tgl_lahir,
            $e->jenis_kelamin,
            $e->alamat,
            $e->no_telp,
            $e->email,
            $e->pend_trkhr,
            $e->jurusan,
            $e->thn_lulus,
            $e->nama_ibu,
            $e->npwp ? "'" . ltrim((string) $e->npwp, "'") : null,
            $e->status,
            $e->jml_ank,
            $e->nama_kd,
            $e->no_kd,
            $e->hubungan,
            $e->subsidiary_id,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
            'V' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
