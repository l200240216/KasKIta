<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Masuk — KasKita</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-kas-background text-slate-900 antialiased">
    <main class="flex min-h-[calc(100dvh-64px)] items-center justify-center px-4 py-8">
        <div class="w-full max-w-[440px]">
            <header class="mb-6 text-center">
                <x-ui.brand />
                <p class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-slate-600">Masuk menggunakan akun yang didaftarkan oleh Bendahara kelompok.</p>
            </header>
            <section class="kas-login-card rounded-xl border border-kas-border bg-white p-6 shadow-sm sm:p-7">
                <h1 class="text-xl font-bold tracking-tight">Masuk ke Akun Anda</h1>
                <p class="mt-1 text-sm leading-relaxed text-slate-600">Sistem akan mengarahkan Anda otomatis ke dasbor Bendahara atau Anggota.</p>
                @if(session('status'))
                    <p role="status" class="mt-4 rounded-lg bg-kas-primary-container p-3 text-sm text-kas-primary">{{ session('status') }}</p>
                @endif
                <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                    @csrf
                    <div>
                        <label for="email" class="mb-1.5 block text-sm font-semibold">Alamat Email</label>
                        <div class="relative">
                            <x-ui.icon name="mail" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-kas-outline" />
                            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" maxlength="150" required autofocus
                                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                                class="kas-login-input pl-10 pr-3 @error('email') border-kas-error @enderror" placeholder="nama@kaskita.id">
                        </div>
                        @error('email')<p id="email-error" role="alert" class="mt-1.5 text-xs leading-relaxed text-kas-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-semibold">Kata Sandi</label>
                        <div class="relative">
                            <x-ui.icon name="lock" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-kas-outline" />
                            <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="255"
                                @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                                class="kas-login-input pl-10 pr-11 @error('password') border-kas-error @enderror" placeholder="Masukkan kata sandi">
                            <button type="button" data-password-toggle aria-controls="password" aria-pressed="false" aria-label="Tampilkan kata sandi" class="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-r-lg text-kas-outline hover:text-kas-primary">
                                <span data-password-show><x-ui.icon name="eye" /></span><span data-password-hide class="hidden"><x-ui.icon name="eye-off" /></span>
                            </button>
                        </div>
                        @error('password')<p role="alert" id="password-error" class="mt-1.5 text-xs text-kas-error">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.button type="submit" class="mt-2 w-full">Masuk ke KasKita</x-ui.button>
                </form>
            </section>
            <div class="mt-6 text-center">
                <a href="{{ route('landing') }}" class="inline-flex items-center gap-2 text-sm text-slate-600 hover:text-kas-primary"><x-ui.icon name="back" /> Kembali ke Beranda</a>
            </div>
        </div>
    </main>
    <footer class="px-4 py-5 text-center text-xs text-slate-500">© {{ now()->year }} KasKita. Platform Pengelolaan Kas Kelompok.</footer>
</body>
</html>
