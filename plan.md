# Rencana Implementasi (`plan.md`) — Fitur Daftar Bacaan Pribadi

Setiap langkah di bawah ini berdiri sendiri, dikerjakan berurutan, dan menghasilkan **tepat satu commit Git**.

> **Catatan Pengujian Concurrency:**
> Acceptance Criteria terkait dua permintaan `POST` serentak (*concurrency safety* dengan `lockForUpdate()`) **tidak diuji menggunakan PHPUnit** karena test suite menggunakan driver SQLite `:memory:` yang tidak mensimulasikan penguncian baris paralel. Kriteria tersebut diverifikasi secara manual pada MySQL 8.0 di Docker Compose pada Langkah 6.

---

## Langkah 1 — Dokumen Spesifikasi, Desain Data, Kontrak API, dan Rencana
- **File:** `PRD.md`, `erd.md`, `openapi.yaml`, `plan.md`
- **Commit:** 1 commit dokumen spesifikasi & rencana (`docs: add PRD, ERD, OpenAPI contract, and implementation plan`)
- **Selesai kalau:** Keempat file ada di root repo, `PRD.md` <= 1 halaman dengan AC yang dapat gagal, `erd.md` memisahkan aturan DB vs kode & strategi locking, `openapi.yaml` mencakup seluruh endpoint dan respons `200`/`201`/`204`/`401`/`404`/`422`, dan belum ada kode aplikasi.

## Langkah 2 — Migrasi Database, Model `ReadingList`, & Factory
- **File:** `backend/database/migrations/2026_11_29_000001_create_reading_lists_table.php`, `backend/app/Models/ReadingList.php` (dengan trait `HasFactory`), `backend/database/factories/ReadingListFactory.php`, serta `backend/database/factories/BookFactory.php` (ditambahkan bila model `Book` belum memiliki factory)
- **Commit:** 1 commit skema database, model, & factory (`feat(db): add reading_lists migration, model, and factories`)
- **Selesai kalau:** `php artisan migrate:fresh` berjalan sukses pada MySQL di container Docker, perintah `SHOW CREATE TABLE reading_lists` menampilkan constraint `UNIQUE (user_id, book_id)`, dua `FOREIGN KEY` (`users` & `books`) dengan `ON DELETE CASCADE`, serta kolom `note VARCHAR(255) NULL`, dan `ReadingList::factory()` serta `Book::factory()` siap dipakai di tes.

## Langkah 3 — Tes Fitur Lebih Dulu (Fase MERAH)
- **File:** `backend/tests/Feature/ReadingListTest.php`
- **Commit:** 1 commit file tes sebelum kode fitur (`test(reading-list): add failing feature tests for reading list AC`)
- **Selesai kalau:** File `ReadingListTest.php` menguji AC `401`, `GET` (urut `created_at desc, id desc` & array kosong), `POST` (sukses `201`, `book_id` tidak ada `422`, duplikat `422`, `note` 255 diterima & 256 ditolak `422`, kuota ke-4 `422`, serta daftar penuh + buku duplikat mengembalikan pesan duplikat), dan `DELETE` (`204` milik sendiri, `404` milik user lain / id tidak ada, serta *cascade* saat buku dihapus) menggunakan `getJson`/`postJson`/`deleteJson`; saat dijalankan via `php artisan test --filter=ReadingListTest`, **tes endpoint `reading-list` gagal (MERAH) karena endpoint belum ada (`404`), bukan karena error class/factory/sintaks** (tes *cascade* boleh sudah hijau karena sudah ditegakkan oleh migrasi pada Langkah 2).

## Langkah 4 — Implementasi Endpoint `POST /api/reading-list` (Fase HIJAU Parsial)
- **File:** `backend/app/Http/Controllers/ReadingListController.php` (method `store`), `backend/routes/api.php`
- **Commit:** 1 commit implementasi `POST` (`feat(api): implement POST /api/reading-list with transaction lock and quota check`)
- **Selesai kalau:** Validasi input, transaksi dengan `lockForUpdate()` pada baris `users`, cek duplikat (beserta penanganan `UniqueConstraintViolationException` -> `422`), dan cek kuota maksimal 3 berjalan sesuai urutan; seluruh test case `POST` di `ReadingListTest` lulus (**HIJAU**), dan `ReadingListTest.php` tidak diubah sedikit pun.

## Langkah 5 — Implementasi Endpoint `GET` & `DELETE /api/reading-list` (Fase HIJAU Penuh)
- **File:** `backend/app/Http/Controllers/ReadingListController.php` (method `index` & `destroy`), `backend/routes/api.php`
- **Commit:** 1 commit implementasi `GET` dan `DELETE` (`feat(api): implement GET and DELETE /api/reading-list endpoints`)
- **Selesai kalau:** `GET /api/reading-list` mengembalikan item user login terurut `created_at desc, id desc` dan `DELETE /api/reading-list/{id}` mengembalikan `204` (atau `404` bila tidak ada/milik user lain); saat menjalankan `php artisan test` secara keseluruhan, **100% tes HIJAU** dan file `ReadingListTest.php` tetap tidak berubah sejak Langkah 3.

## Langkah 6 — Integrasi Frontend Vue.js & Verifikasi End-to-End Docker Compose
- **File:** `frontend/src/views/BooksView.vue`
- **Commit:** 1 commit integrasi UI frontend (`feat(ui): add personal reading list section and actions in BooksView`)
- **Selesai kalau:** `docker compose up -d --build` berjalan normal, fitur daftar bacaan (lihat daftar, tambah dengan `note` opsional, indikator kuota `x/3`, hapus, serta tampil pesan error `422`) berfungsi dari browser di `http://localhost`, dan verifikasi manual **dua permintaan `curl` `POST` paralel** pada MySQL Docker saat daftar berisi 2 buku menghasilkan **tepat satu respons `201` dan satu respons `422`**.
