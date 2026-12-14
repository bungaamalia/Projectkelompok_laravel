<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Password - Sistem Presensi UCS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', sans-serif;
        }
        .auth-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            max-width: 440px;
            width: 100%;
            padding: 2.25rem;
        }
        .btn-purple {
            background-color: #6d28d9;
            color: #fff;
            border: none;
        }
        .btn-purple:hover {
            background-color: #5b21b6;
            color: #fff;
        }
    </style>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=ucs1">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=ucs1">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=ucs1">
</head>
<body>
    <div class="auth-card mx-3">
        <div class="text-center mb-4">
            <div class="bg-success bg-opacity-10 text-success rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 56px; height: 56px;">
                <i class="fa-solid fa-key fs-4"></i>
            </div>
            <h4 class="fw-bold mb-1">Buat Password Baru</h4>
            <p class="text-muted small mb-0">Silakan masukkan password baru untuk akun Anda.</p>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger small">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div class="mb-3">
                <label class="form-label fw-semibold small">Alamat Email</label>
                <input type="email" name="email" class="form-control bg-light" value="{{ old('email', $email) }}" required readonly>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold small">Password Baru (Minimal 6 karakter)</label>
                <input type="password" name="password" class="form-control" placeholder="Masukkan password baru" required autofocus>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold small">Konfirmasi Password Baru</label>
                <input type="password" name="password_confirmation" class="form-control" placeholder="Ulangi password baru" required>
            </div>

            <button type="submit" class="btn btn-purple w-100 py-2 fw-semibold">
                <i class="fa-solid fa-check me-1"></i> Simpan Password Baru
            </button>
        </form>
    </div>
</body>
</html>