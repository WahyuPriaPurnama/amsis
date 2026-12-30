<?php

namespace App\Imports;

use App\Models\HRD\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

HeadingRowFormatter::default('none');

class EmployeeImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows)
    {
        $role = Auth::user()?->roles->pluck('name')->first();
        $subsidiaryId = match ($role) {
            'super-admin', 'holding-admin' => null,
            'eln-admin' => 2,
            'eln2-admin' => 3,
            'bofi-admin' => 4,
            'haka-admin' => 5,
            'rmm-admin' => 6,
            default => null,
        };

        foreach ($rows as $row) {
            $nip = $this->cleanString($row['NIP'] ?? null);
            $nik = $this->cleanString(isset($row['NIK']) ? ltrim((string) $row['NIK'], "'") : null);
            $npwp = $this->cleanString(isset($row['NPWP']) ? ltrim((string) $row['NPWP'], "'") : null);

            if (! $nip && ! $nik) {
                info('⚠️ Skipped import: NIP dan NIK kosong.');
                continue;
            }

            // Cari record lama: prioritaskan NIP, lalu fallback ke NIK
            $existing = $this->findExistingEmployee($nip, $nik);
            $resolvedSubsidiaryId = $subsidiaryId ?? ($row['PLANT'] ?? $existing?->subsidiary_id);

            $payload = [
                'nip' => $nip ?? $existing?->nip,
                'nama' => isset($row['NAMA']) && $row['NAMA'] !== ''
                    ? Str::title(trim((string) $row['NAMA']))
                    : $existing?->nama,
                'nik' => $nik ?? $existing?->nik,
                'divisi' => $this->valueOrExisting($row['DIVISI'] ?? null, $existing?->divisi),
                'departemen' => $this->valueOrExisting($row['DEPARTEMEN'] ?? null, $existing?->departemen),
                'seksi' => $this->valueOrExisting($row['SEKSI'] ?? null, $existing?->seksi),
                'posisi' => $this->valueOrExisting($row['POSISI'] ?? null, $existing?->posisi),
                'status_peg' => $this->valueOrExisting($row['STATUS PEGAWAI'] ?? null, $existing?->status_peg),
                'tgl_masuk' => $this->valueOrExisting($row['TANGGAL MASUK'] ?? null, $existing?->tgl_masuk),
                'awal_kontrak' => $this->valueOrExisting($row['AWAL KONTRAK'] ?? null, $existing?->awal_kontrak),
                'akhir_kontrak' => $this->valueOrExisting($row['AKHIR KONTRAK'] ?? null, $existing?->akhir_kontrak),
                'tmpt_lahir' => $this->valueOrExisting($row['TEMPAT LAHIR'] ?? null, $existing?->tmpt_lahir),
                'tgl_lahir' => $this->valueOrExisting($row['TANGGAL LAHIR'] ?? null, $existing?->tgl_lahir),
                'jenis_kelamin' => $this->valueOrExisting($row['L/P'] ?? null, $existing?->jenis_kelamin),
                'alamat' => $this->valueOrExisting($row['ALAMAT'] ?? null, $existing?->alamat),
                'no_telp' => $this->valueOrExisting($row['NO. TELP'] ?? null, $existing?->no_telp),
                'email' => $this->valueOrExisting($row['EMAIL'] ?? null, $existing?->email),
                'pend_trkhr' => $this->valueOrExisting($row['PENDIDIKAN TERAKHIR'] ?? null, $existing?->pend_trkhr),
                'jurusan' => $this->valueOrExisting($row['JURUSAN'] ?? null, $existing?->jurusan),
                'thn_lulus' => $this->valueOrExisting($row['TAHUN LULUS'] ?? null, $existing?->thn_lulus),
                'nama_ibu' => $this->valueOrExisting($row['NAMA IBU'] ?? null, $existing?->nama_ibu),
                'npwp' => $npwp ?? $existing?->npwp,
                'status' => $this->valueOrExisting($row['STATUS PERKAWINAN'] ?? null, $existing?->status),
                'jml_ank' => $this->valueOrExisting($row['JUMLAH ANAK'] ?? null, $existing?->jml_ank),
                'nama_kd' => $this->valueOrExisting($row['NAMA KONTAK DARURAT'] ?? null, $existing?->nama_kd),
                'no_kd' => $this->valueOrExisting($row['NOMOR KONTAK DARURAT'] ?? null, $existing?->no_kd),
                'hubungan' => $this->valueOrExisting($row['HUBUNGAN'] ?? null, $existing?->hubungan),
                'subsidiary_id' => $resolvedSubsidiaryId,
            ];

            if ($existing) {
                $existing->update($payload);
                $employee = $existing->fresh();
                info("🔄 Updated employee: {$employee->nama} (NIP: {$employee->nip})");
            } else {
                $employee = Employee::create($payload);
                info("➕ Created employee: {$employee->nama} (NIP: {$employee->nip})");
            }

            $this->syncUser($employee, $row);
        }
    }

    private function findExistingEmployee(?string $nip, ?string $nik): ?Employee
    {
        if ($nip) {
            $byNip = Employee::where('nip', $nip)->first();
            if ($byNip) {
                return $byNip;
            }
        }

        if ($nik) {
            return Employee::where('nik', $nik)->first();
        }

        return null;
    }

    private function syncUser(Employee $employee, Collection $row): void
    {
        $user = User::where('employee_id', $employee->id)->first();

        if (! $user) {
            $baseEmail = $this->cleanString($row['EMAIL'] ?? null)
                ?? strtolower(Str::slug($employee->nama, '.')) . '@example.local';
            $uniqueEmail = $this->generateUniqueEmail($baseEmail);

            $user = User::create([
                'name' => $employee->nama,
                'email' => $uniqueEmail,
                'password' => bcrypt('Karyawan_2025'),
                'employee_id' => $employee->id,
                'subsidiary_id' => $employee->subsidiary_id,
            ]);

            $user->assignRole('employee');
            info("👤 User dibuat untuk {$employee->nama} | Email: {$uniqueEmail}");
            return;
        }

        // Update nama & subsidiary saja; password tidak di-reset agar tidak mengganggu login user
        $user->update([
            'name' => $employee->nama,
            'subsidiary_id' => $employee->subsidiary_id,
        ]);
        info("🔄 User disinkronkan untuk {$employee->nama}");
    }

    private function cleanString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function valueOrExisting(mixed $incoming, mixed $existing): mixed
    {
        if ($incoming === null || (is_string($incoming) && trim($incoming) === '')) {
            return $existing;
        }

        return $incoming;
    }

    private function generateUniqueEmail(string $base): string
    {
        if (! User::where('email', $base)->exists()) {
            return $base;
        }

        $parts = explode('@', $base, 2);
        $local = $parts[0];
        $domain = $parts[1] ?? null;
        $counter = 1;

        while (true) {
            $candidate = $domain
                ? "{$local}{$counter}@{$domain}"
                : "{$local}{$counter}";

            if (! User::where('email', $candidate)->exists()) {
                return $candidate;
            }

            $counter++;
        }
    }

    public function headingRow(): int
    {
        return 1;
    }
}
