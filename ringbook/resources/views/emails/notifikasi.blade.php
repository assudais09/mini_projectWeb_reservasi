<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subjek }}</title>
</head>
<body style="font-family: 'Segoe UI', Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 24px; color: #1e293b;">
    <div style="max-width: 560px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden;">
        <div style="background-color: #0f172a; color: #ffffff; padding: 20px 24px;">
            <h1 style="margin: 0; font-size: 18px; font-weight: 700;">
                🥊 Ring<span style="color: #ef4444;">Book</span>
            </h1>
            <p style="margin: 4px 0 0; font-size: 12px; color: #94a3b8;">Athletic Boxing Gym</p>
        </div>

        <div style="padding: 24px;">
            <h2 style="margin: 0 0 12px; font-size: 18px; color: #0f172a;">{{ $subjek }}</h2>
            <p style="margin: 0 0 12px; font-size: 14px; line-height: 1.6;">
                Halo <strong>{{ $penerima->nama }}</strong>,
            </p>
            <div style="font-size: 14px; line-height: 1.7; color: #334155; white-space: pre-line;">{{ $pesan }}</div>
        </div>

        <div style="background-color: #f8fafc; padding: 16px 24px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b;">
            Email ini dikirim otomatis oleh sistem reservasi RingBook.
        </div>
    </div>
</body>
</html>
