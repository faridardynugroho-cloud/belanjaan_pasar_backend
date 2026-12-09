<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title>Kode verifikasi Belanjaan Pasar</title>
</head>
<body style="margin:0;padding:0;background:#f4f5f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;overflow:hidden;">

          <tr>
            <td align="center" style="padding:32px 24px 8px;">
              {{-- Ganti dengan URL logo publik (https), bukan file lokal --}}
              <img src="https://www.belanjaanpasar.com/images/email/logoapps.png" alt="Belanjaan Pasar" height="60" style="display:block;height:60px;border:0;">
            </td>
          </tr>

          <tr>
            <td align="center" style="padding:2px 32px 0;">
              <h1 style="margin:0;font-size:22px;line-height:30px;color:#111827;">Verifikasi email kamu</h1>
              <p style="margin:12px 0 0;font-size:15px;line-height:22px;color:#4b5563;">
                Masukkan kode berikut di aplikasi Belanjaan Pasar untuk menyelesaikan pendaftaran.
              </p>
            </td>
          </tr>

          <tr>
            <td align="center" style="padding:24px 24px 8px;">
              <table role="presentation" cellpadding="0" cellspacing="0">
                <tr>
                  @foreach (str_split($code) as $digit)
                    <td align="center" style="width:44px;height:56px;margin:0;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-size:28px;font-weight:700;color:#166534;font-family:'Courier New',monospace;">{{ $digit }}</td>
                    @if (! $loop->last)<td style="width:6px;"></td>@endif
                  @endforeach
                </tr>
              </table>
              <p style="margin:12px 0 0;font-size:13px;color:#6b7280;">Kode: <strong>{{ $code }}</strong></p>
            </td>
          </tr>

          <tr>
            <td align="center" style="padding:16px 32px 32px;">
              <p style="margin:0;font-size:14px;line-height:21px;color:#4b5563;">
                Kode berlaku <strong>{{ $minutes }} menit</strong> dan hanya bisa dipakai sekali.<br>
                <strong>Jangan bagikan kode ini ke siapa pun</strong>, termasuk yang mengaku dari Belanjaan Pasar.
              </p>
            </td>
          </tr>

          <tr>
            <td style="border-top:1px solid #e5e7eb;padding:20px 32px;">
              <p style="margin:0;font-size:12px;line-height:18px;color:#9ca3af;text-align:center;">
                Kamu menerima email ini karena ada pendaftaran akun Belanjaan Pasar dengan alamat email ini.
                Kalau itu bukan kamu, abaikan saja email ini.<br><br>
                © {{ date('Y') }} Belanjaan Pasar
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>