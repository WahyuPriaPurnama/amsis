<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Surat Cuti - {{ $leave->employee?->nama ?? 'Karyawan' }}</title>
    <style>
        @page {
            margin: 10mm 12mm;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 9px;
            color: #111827;
            line-height: 1.3;
            margin: 0;
        }

        .header-table {
            width: 100%;
            border-bottom: 1.5px solid #111827;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }

        .company-name {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
        }

        .company-sub {
            font-size: 8px;
            color: #4b5563;
        }

        .doc-title {
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            margin: 4px 0 6px;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }

        .meta-table td {
            padding: 1.5px 3px;
            vertical-align: top;
        }

        .meta-label {
            width: 28%;
            font-weight: bold;
        }

        .reason-box {
            border: 1px solid #9ca3af;
            background-color: #f9fafb;
            padding: 4px 6px;
            min-height: 24px;
            margin-bottom: 6px;
            white-space: pre-line;
            font-size: 8.5px;
        }

        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            text-align: center;
        }

        .sign-table td {
            width: 33.33%;
            vertical-align: top;
            padding: 0 4px;
        }

        .sign-title {
            font-size: 8px;
            font-weight: bold;
        }

        .sign-slot {
            height: 44px;
            margin: 2px 0;
        }

        .sign-slot img {
            max-height: 42px;
            max-width: 95px;
        }

        .stamp {
            display: inline-block;
            margin-top: 12px;
            padding: 1px 5px;
            font-size: 7.5px;
            font-weight: bold;
            border: 1px solid #15803d;
            color: #15803d;
        }

        .signer-name {
            font-weight: bold;
            text-decoration: underline;
            font-size: 8.5px;
        }

        .signer-role {
            font-size: 7.5px;
            color: #4b5563;
        }

        .signer-time {
            font-size: 7px;
            color: #6b7280;
        }
    </style>
</head>

<body>
    @php
    $subsidiary = $leave->employee?->subsidiary;
    $logoFile = $subsidiary?->logo ? storage_path('app/public/subsidiary/logo/' . $subsidiary->logo) : null;

    $makerTtd = $leave->employee?->ttd ? storage_path('app/public/ttd/' . $leave->employee->ttd) : null;
    $bodTtd = ($leave->bod_approved_at && $leave->bod?->ttd) ? storage_path('app/public/ttd/' . $leave->bod->ttd) : null;
    $hrdTtd = ($leave->hrd_acknowledged_at && $leave->hrd?->ttd) ? storage_path('app/public/ttd/' . $leave->hrd->ttd) : null;

    $balance = $leave->employee?->currentLeaveBalance;
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 75%; vertical-align: middle;">
                <p class="company-name">{{ $subsidiary?->name ?? 'PERUSAHAAN' }}</p>
                <div class="company-sub">HRD — Surat Izin Cuti Tahunan</div>
            </td>
            <td style="width: 25%; text-align: right; vertical-align: middle;">
                @if ($logoFile && is_file($logoFile))
                <img src="{{ $logoFile }}" alt="Logo" style="max-height: 28px; max-width: 90px;">
                @endif
            </td>
        </tr>
    </table>

    <div class="doc-title">Formulir Pengajuan Cuti Tahunan</div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Nama / NIP</td>
            <td>: {{ $leave->employee?->nama ?? '-' }} ({{ $leave->employee?->nip ?? '-' }})</td>
        </tr>
        <tr>
            <td class="meta-label">Unit / Divisi</td>
            <td>: {{ $subsidiary?->name ?? '-' }} / {{ $leave->employee?->divisi ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Jabatan</td>
            <td>: {{ $leave->employee?->posisi ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tanggal Cuti</td>
            <td>: <strong>{{ $leave->start_date->format('d/m/Y') }}</strong> s/d <strong>{{ $leave->end_date->format('d/m/Y') }}</strong> (<strong>{{ $leave->total_days }} Hari</strong>)</td>
        </tr>
        <tr>
            <td class="meta-label">Sisa Kuota / Status</td>
            <td>:
                @if ($balance)
                {{ $balance->remaining_quota }}/{{ $balance->total_quota }} Hari |
                @endif
                {{ strtoupper(str_replace('_', ' ', $leave->status)) }}
            </td>
        </tr>
    </table>

    <div class="reason-box"><strong>Alasan:</strong> {{ $leave->reason }}</div>

    <table class="sign-table">
        <tr>
            <td>
                <div class="sign-title">Pemohon (Maker)</div>
                <div class="sign-slot">
                    @if ($makerTtd && is_file($makerTtd))
                    <img src="{{ $makerTtd }}" alt="TTD Maker">
                    @endif
                </div>
                <div class="signer-name">{{ $leave->employee?->nama ?? '................' }}</div>
                <div class="signer-role">{{ $leave->employee?->posisi ?? 'Karyawan' }}</div>
                <div class="signer-time">{{ $leave->created_at?->format('d/m/Y H:i') }}</div>
            </td>
            <td>
                <div class="sign-title">Disetujui (BOD)</div>
                <div class="sign-slot">
                    @if ($bodTtd && is_file($bodTtd))
                    <img src="{{ $bodTtd }}" alt="TTD BOD">
                    @elseif ($leave->bod_approved_at)
                    <span class="stamp">APPROVED</span>
                    @endif
                </div>
                <div class="signer-name">{{ $leave->bod?->nama ?? '................' }}</div>
                <div class="signer-role">{{ $leave->bod?->posisi ?? 'Atasan / BOD' }}</div>
                <div class="signer-time">{{ $leave->bod_approved_at?->format('d/m/Y H:i') ?? '-' }}</div>
            </td>
            <td>
                <div class="sign-title">Mengetahui (HRD)</div>
                <div class="sign-slot">
                    @if ($hrdTtd && is_file($hrdTtd))
                    <img src="{{ $hrdTtd }}" alt="TTD HRD">
                    @elseif ($leave->hrd_acknowledged_at)
                    <span class="stamp">DIKETAHUI HRD</span>
                    @endif
                </div>
                <div class="signer-name">{{ $leave->hrd?->nama ?? '................' }}</div>
                <div class="signer-role">{{ $leave->hrd?->posisi ?? 'HRD' }}</div>
                <div class="signer-time">{{ $leave->hrd_acknowledged_at?->format('d/m/Y H:i') ?? '-' }}</div>
            </td>
        </tr>
    </table>
</body>

</html>