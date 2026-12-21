<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Undangan Kolaborasi Buku Tabungan</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f8fafc; color: #1e293b; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; overflow: hidden;">
        <div style="background: #4f46e5; color: #ffffff; padding: 20px 24px;">
            <h1 style="margin: 0; font-size: 18px;">SisaJejakUang - Undangan Buku Bersama</h1>
        </div>
        <div style="padding: 24px; line-height: 1.6; font-size: 14px;">
            <p>Halo,</p>
            <p>
                <strong>{{ $inviterName }}</strong> ({{ $inviterEmail }}) mengundang Anda untuk berkolaborasi pada buku tabungan:
            </p>
            <div style="background: #f1f5f9; border-radius: 12px; padding: 14px 16px; margin: 16px 0;">
                <p style="margin: 0 0 6px;"><strong>Buku Tabungan:</strong> {{ $bookName }}</p>
                <p style="margin: 0 0 6px;"><strong>Peran Akses:</strong> {{ $roleLabel }}</p>
                <p style="margin: 0;"><strong>Berlaku Hingga:</strong> {{ $expiresAt }}</p>
            </div>
            <p>Klik tombol di bawah ini setelah login menggunakan email Anda untuk menerima atau menolak undangan ini:</p>
            <p style="margin: 22px 0;">
                <a href="{{ $acceptUrl }}" style="display: inline-block; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: bold; padding: 12px 20px; border-radius: 10px;">
                    Buka Undangan Buku Tabungan
                </a>
            </p>
            <p style="font-size: 12px; color: #64748b;">
                Jika tombol tidak berfungsi, salin tautan berikut ke browser Anda:<br>
                <a href="{{ $acceptUrl }}" style="color: #4f46e5;">{{ $acceptUrl }}</a>
            </p>
        </div>
    </div>
</body>
</html>
