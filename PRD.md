# PRD — Fitur Daftar Bacaan Pribadi (`Reading List`)

## 1. Masalah
Pada aplikasi Katalog Buku saat ini, pengguna terautentikasi hanya dapat melihat dan mengelola seluruh daftar koleksi buku secara umum. Pengguna belum memiliki cara untuk menyimpan buku yang ingin dibaca ke daftar pribadi mereka. Batas maksimal 3 buku diterapkan agar daftar bacaan tetap fokus dan mendorong pengguna menyelesaikan bacaannya, bukan sekadar menumpuk daftar tanpa dibaca.

## 2. Penggunanya Siapa
**Pengguna terautentikasi** (pembaca/anggota katalog yang telah login menggunakan token Laravel Sanctum). Setiap pengguna memiliki daftar bacaan pribadi yang terisolasi dari pengguna lain.

## 3. Out of Scope
Hal-hal berikut **tidak** termasuk dalam cakupan fitur ini:
- Mengedit catatan (`note`) item daftar bacaan yang sudah tersimpan.
- Mengubah urutan atau mengatur peringkat prioritas buku di dalam daftar bacaan.
- Membagikan daftar bacaan ke publik atau ke pengguna lain.
- Notifikasi/pengingat email serta manajemen peminjaman fisik/stok buku.

## 4. Acceptance Criteria
Seluruh endpoint `/api/reading-list*` bersifat privat dan wajib menyertakan Bearer Token valid:

1. **Autentikasi Wajib (`401`):**
   Permintaan ke `GET /api/reading-list`, `POST /api/reading-list`, atau `DELETE /api/reading-list/{id}` tanpa token valid ditolak **`401 Unauthorized`**.
2. **Melihat Daftar Bacaan Pribadi (`200`):**
   `GET /api/reading-list` mengembalikan **`200 OK`** berisi daftar item milik pengguna yang login saja (jika daftar masih kosong, mengembalikan `200 OK` dengan array kosong).
3. **Menambah Buku & Urutan Validasi `POST /api/reading-list`:**
   Pengecekan dijalankan berurutan: **autentikasi -> validasi input (`book_id` ada, tidak duplikat, `note` valid) -> kuota maksimal 3 buku**, dengan pesan error berbeda tiap kasus:
   - Sukses menambahkan buku: **`201 Created`**.
   - `book_id` tidak ditemukan di tabel `books`: ditolak **`422`** (pesan spesifik buku tidak ditemukan).
   - Buku sudah ada di daftar bacaan pengguna yang sama (duplikat): ditolak **`422`** (pesan spesifik buku duplikat).
   - `note` melebihi **255 karakter**: ditolak **`422`** (pesan spesifik batas panjang catatan).
   - Pengguna sudah memiliki **3 buku**; permintaan ke-4 ditolak **`422`** (pesan spesifik kuota maksimal 3 tercapai).
   - *Contoh urutan validasi:* Jika daftar sudah penuh (3 buku) dan pengguna mengirim `book_id` yang sudah ada di daftarnya, respons harus menampilkan pesan **duplikat**, bukan pesan kuota penuh.
4. **Konsistensi Batas Kuota pada Permintaan Bersamaan:**
   Dua permintaan `POST` yang dikirim serentak saat daftar berisi 2 buku harus menghasilkan tepat satu **`201`** dan satu **`422`**; total akhir item pengguna tidak pernah lebih dari 3.
5. **Menghapus Item & Integritas Katalog (`204` / `404` / Cascade):**
   - Menghapus item milik sendiri via `DELETE /api/reading-list/{id}` berhasil dengan **`204 No Content`** (kuota berkurang sehingga dapat menambah buku baru).
   - Menghapus item dengan `id` tidak ada **atau milik pengguna lain** ditolak **`404 Not Found`**.
   - Jika suatu buku dihapus dari katalog (`books`), seluruh item daftar bacaan yang merujuk buku tersebut ikut terhapus otomatis (*cascade* di database).
