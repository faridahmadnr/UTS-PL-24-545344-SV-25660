# AGENTS.md — Panduan Kerja Agent untuk UTS-KEPL-545344-FARID

Dokumen ini menjadi acuan kerja seluruh agent saat mengembangkan fitur **Daftar Bacaan Pribadi (`reading_lists`)** pada repositori ini.

## 1. Stack Proyek & Perintah Menjalankan Tes
- **Backend:** PHP `^8.2`, Laravel `^12.0`, Laravel Sanctum `^4.0`, PHPUnit `^11.5.50` (`backend/`).
- **Database:** MySQL `8.0` pada Docker Compose (`db_uts_kepl`), dan SQLite `:memory:` untuk PHPUnit (`backend/phpunit.xml`).
- **Frontend:** Vue `^3.5.42`, Vue Router `^5.4.0`, Axios `^1.20.0`, Vite `^8.3.0` (`frontend/`).
- **Perintah Menjalankan Tes:**
  - Tes backend lokal: `cd backend && php artisan test` (atau `composer test`).
  - Menjalankan stack penuh: `docker compose up -d --build` dari root repo.

## 2. Aturan Kerja Wajib
1. **Urutan Wajib:** `PRD.md` -> `erd.md` + migrasi -> `openapi.yaml` -> `plan.md` -> tes merah -> kode -> frontend.
2. **Satu Langkah di `plan.md` = Satu Commit:** Jangan menggabungkan beberapa langkah ke dalam satu commit.
3. **Test-First (TDD):** Commit tes (`backend/tests/Feature/ReadingListTest.php`) harus masuk **SEBELUM** commit kodenya.
4. **Integritas Tes:** Dilarang mengubah, melonggarkan, atau menghapus tes agar menjadi hijau. Jika tes merah, perbaiki kodenya.
5. **Penegakan Constraint di Database:** Aturan yang bisa ditegakkan oleh database (`UNIQUE`, `FOREIGN KEY`, `NULLABLE`) wajib ditegakkan di level skema database (migrasi), bukan hanya di kode aplikasi.
6. **Checkpoint Persetujuan:** Setelah menyelesaikan satu dokumen atau satu langkah, berhenti dan minta persetujuan pengguna sebelum lanjut ke langkah berikutnya.

## 3. Kontrak & Aturan Bisnis Fitur `reading_lists`
- **Autentikasi:** Seluruh endpoint `/api/reading-list*` wajib terproteksi `auth:sanctum` (`401 Unauthorized` bila tanpa token).
- **Urutan Pengecekan `POST /api/reading-list`:**
  1. Autentikasi (`401`).
  2. Validasi `book_id` ada di tabel `books` (`422` dengan pesan spesifik) dan belum ada di daftar bacaan user (`unique(user_id, book_id)`, `422` dengan pesan spesifik).
  3. Kuota maksimal **3 buku per pengguna** (`422` dengan pesan spesifik batas kuota tercapai).
- **Concurrency Safety (Anti Race Condition):**
  - Pengecekan kuota maksimal 3 dan proses `INSERT` wajib dibungkus `DB::transaction()` dengan *pessimistic locking* (`lockForUpdate()` pada baris `users` milik user terkait) agar dua request serentak tidak menghasilkan buku ke-4.
- **Aturan `DELETE /api/reading-list/{id}`:**
  - Sukses hapus: **`204 No Content`**.
  - Item tidak ditemukan **atau milik pengguna lain**: **`404 Not Found`** (query di-scope ke `user_id` pengguna yang login).
- **Keamanan:** Jangan pernah meng-commit `.env`, `backend/.env`, atau `frontend/.env`.
