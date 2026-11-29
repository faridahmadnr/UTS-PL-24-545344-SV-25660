# ERD & Skema Data — Fitur Daftar Bacaan Pribadi (`reading_lists`)

## 1. Diagram Relasi Entitas

```
+----------------+       1 : N       +------------------+       N : 1       +----------------+
|     users      |-------------------|  reading_lists   |-------------------|     books      |
+----------------+  cascadeOnDelete  +------------------+  cascadeOnDelete  +----------------+
| id (PK)        |                   | id (PK)          |                   | id (PK)        |
| name           |                   | user_id (FK, UQ) |                   | title          |
| email (UQ)     |                   | book_id (FK, UQ) |                   | author         |
| password       |                   | note (nullable)  |                   | year           |
| ...            |                   | created_at       |                   | description    |
+----------------+                   | updated_at       |                   | ...            |
                                     +------------------+                   +----------------+
```

## 2. Struktur Tabel `reading_lists`

| Kolom | Tipe Data (MySQL / Laravel) | Nullable | Constraint & Relasi | Keterangan |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` (`id()`) | Tidak | `PRIMARY KEY`, `AUTO_INCREMENT` | ID unik item daftar bacaan |
| `user_id` | `BIGINT UNSIGNED` (`foreignId`) | Tidak | `FOREIGN KEY` -> `users(id)` `ON DELETE CASCADE`, bagian dari `UNIQUE(user_id, book_id)` | Pemilik daftar bacaan |
| `book_id` | `BIGINT UNSIGNED` (`foreignId`) | Tidak | `FOREIGN KEY` -> `books(id)` `ON DELETE CASCADE`, bagian dari `UNIQUE(user_id, book_id)` | Buku yang disimpan |
| `note` | `VARCHAR(255)` (`string(255)`) | **Ya** | Maksimal 255 karakter di skema database | Catatan singkat opsional dari pembaca |
| `created_at` | `TIMESTAMP` | Ya | - | Waktu ditambahkan |
| `updated_at` | `TIMESTAMP` | Ya | - | Waktu pembaruan |

**Indeks & Constraint Tambahan:**
- `UNIQUE KEY reading_lists_user_id_book_id_unique (user_id, book_id)`

---

## 3. Pembagian Penegakan Aturan (Database vs Kode Aplikasi)

### A. Ditegakkan Langsung di Database (Skema Migrasi)
1. **Keunikan `(user_id, book_id)` (`UNIQUE`):** Mencegah satu pengguna menyimpan buku yang sama dua kali di level penyimpanan.
2. **Integritas Referensial (`FOREIGN KEY`):** `user_id` wajib merujuk `users.id` dan `book_id` wajib merujuk `books.id`.
3. **Penghapusan Berantai (`ON DELETE CASCADE`):** Jika baris di `users` atau `books` dihapus, item `reading_lists` terkait ikut terhapus otomatis oleh database.
4. **Sifat Opsional `note` (`NULLABLE`):** Kolom `note` mengizinkan `NULL` jika pengguna tidak mengisi catatan.
5. **Panjang Maksimal `note` (`VARCHAR(255)`):** Batas `VARCHAR(255)` ditegakkan oleh MySQL di lingkungan produksi/Docker; namun pada SQLite (lingkungan tes PHPUnit), panjang `VARCHAR(255)` tidak dibatasi oleh mesin database, sehingga penegakan batas `max:255` pada saat tes dilakukan oleh validasi di kode aplikasi.

### B. Ditegakkan di Kode Aplikasi (Controller / Request Validation)
1. **Kuota Maksimal 3 Buku per Pengguna:** Database relasional standar tidak menegakkan batas jumlah baris per `user_id` secara deklaratif; aturan maksimal 3 buku dicek dan ditolak (`422`) di kode aplikasi.
2. **Urutan Pengecekan Validasi `POST`:** Autentikasi (`401`) -> validasi format & eksistensi (`book_id` ada di `books`, `note <= 255`) -> di dalam transaksi setelah lock: cek duplikat (`422`) -> cek kuota maksimal 3 (`422`), agar pesan error spesifik dan konsisten.
3. **Isolasi Kepemilikan & Pengurutan `GET` / `DELETE`:** Query selalu di-scope ke `user_id` pengguna yang login (`404` jika `DELETE` menyasar item milik pengguna lain). Hasil `GET /api/reading-list` selalu diurutkan berdasarkan `created_at desc`, lalu `id desc`.

---

## 4. Strategi Keamanan Permintaan Bersamaan (*Concurrency Safety*)

Untuk mencegah *race condition* ketika dua permintaan `POST /api/reading-list` masuk secara serentak saat daftar berisi 2 buku:
1. Validasi awal memastikan `book_id` ada di `books` dan panjang `note <= 255`.
2. Proses pengecekan duplikat, pengecekan kuota, dan penyimpanan (`INSERT`) dibungkus di dalam **`DB::transaction()`**.
3. Di awal transaksi, aplikasi mengunci baris milik pengguna terkait pada tabel `users` menggunakan *pessimistic locking*:
   `User::whereKey($userId)->lockForUpdate()->first()` (menghasilkan `SELECT ... FOR UPDATE` di MySQL InnoDB).
4. **Setelah** baris `users` terkunci di dalam transaksi, aplikasi mengecek apakah `book_id` sudah ada (duplikat -> `422`), **baru kemudian** mengecek apakah jumlah item user sudah mencapai `3` (kuota penuh -> `422`), lalu melakukan `INSERT`.
5. Sebagai pengaman lapis kedua (*defense in depth*), aplikasi menangkap `Illuminate\Database\UniqueConstraintViolationException` dan mengembalikan respons **`422`** dengan pesan duplikat (bukan `500 Internal Server Error`).
6. Request kedua yang datang bersamaan akan tertahan menunggu lock baris `users` dilepas oleh transaksi pertama. Setelah transaksi pertama selesai menyimpan buku ke-3 dan melakukan `COMMIT`, transaksi kedua menghitung ulang jumlah item, mendapati jumlah sudah `3`, lalu mengembalikan `422 Unprocessable Entity`.

> **Catatan Pengujian Locking:**
> Mekanisme `lockForUpdate()` tidak menguji penguncian baris paralel pada driver **SQLite `:memory:`** yang digunakan PHPUnit lokal (SQLite memakai *database-level lock* dan berjalan sekuensial per koneksi tes). Verifikasi perilaku *concurrent requests* terhadap `lockForUpdate()` dilakukan secara manual pada **MySQL 8.0 di Docker Compose**.
