# Sonora

Platform rating dan ulasan lagu berbasis Laravel. Aplikasi mencakup katalog lagu, pencarian dan filter, leaderboard, detail distribusi rating, ulasan, CRUD lagu untuk admin, pendaftaran/login, serta login Google opsional.

## Menjalankan aplikasi

1. Pastikan PHP dan Composer tersedia.
2. Salin `.env.example` menjadi `.env`, lalu isi `APP_KEY` dengan menjalankan `php artisan key:generate`.
3. Atur koneksi database di `.env`. Konfigurasi bawaan memakai SQLite.
4. Jalankan migrasi dan data demo:

   ```sh
   php artisan migrate --seed
   ```

5. Jalankan server:

   ```sh
   php artisan serve
   ```

6. Buka `http://127.0.0.1:8000`.

Akun admin demo: `admin@sonora.test` / `password`.

## Login Google (opsional)

Buat OAuth 2.0 Client ID tipe Web application di [Google Cloud Console](https://console.cloud.google.com/apis/credentials), daftarkan origin aplikasi (misalnya `http://127.0.0.1:8000`), lalu atur:

```env
GOOGLE_CLIENT_ID=your-client-id
```

Kosongkan variabel tersebut untuk menonaktifkan integrasi login Google.

## Struktur fitur Laravel

- `app/Http/Controllers/`: API aplikasi, sinkronisasi katalog iTunes, dan verifikasi Google.
- `app/Models/`: model pengguna, lagu, dan rating.
- `database/migrations/`: skema tabel aplikasi.
- `database/seeders/`: akun admin demo.
- `resources/views/`: halaman beranda, login, dan pendaftaran Blade.
- `public/assets/`: CSS dan JavaScript frontend.
- `routes/web.php`: halaman dan endpoint aplikasi.

Folder `PROJECT-SONORA/` adalah sumber PHP lama yang dipertahankan sebagai referensi. Menjalankan Laravel tidak lagi membutuhkan database atau file PHP dari folder tersebut.

Migrasi Laravel menyiapkan skema tabel baru, tetapi tidak menyalin data pengguna/lagu dari database MySQL lama. Atur kredensial database Laravel di `.env` sebelum menjalankan migrasi pada database tujuan.
