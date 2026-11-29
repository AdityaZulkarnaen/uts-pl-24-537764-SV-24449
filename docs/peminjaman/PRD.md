# PRD — Peminjaman Alat Lab

## Masalah

Laboran mencatat alat yang dipinjam mahasiswa di buku tulis. Kolom `quantity` di aplikasi
hanya menyatakan jumlah alat yang dimiliki, bukan yang ada di rak. Akibatnya laboran tidak
tahu berapa unit yang masih bisa dipinjamkan, siapa yang belum mengembalikan, dan alat
rusak berat kadang ikut terpinjam.

## Penggunanya siapa

**Laboran** yang sudah login. Mahasiswa tidak punya akun; laboran mencatat peminjaman atas
nama mahasiswa (nama + NIM) di meja layanan.

## Out of scope

- Mahasiswa mengajukan pinjaman sendiri, persetujuan berjenjang, atau notifikasi.
- Denda keterlambatan dan perpanjangan pinjaman.
- Mengubah atau menghapus catatan peminjaman (riwayat hanya bertambah).
- Pemesanan (booking) untuk tanggal mendatang.

## Acceptance criteria

Semua endpoint di bawah butuh token; tanpa token dijawab `401`.
"Tersedia" = `items.quantity` − total `quantity` peminjaman yang belum dikembalikan.

| ID | Kriteria |
|---|---|
| AC-1 | `POST /api/loans` dengan data valid dijawab `201`; peminjaman tersimpan dengan `returned_at = null` dan `available` alat itu berkurang sebanyak `quantity`. |
| AC-2 | Meminjam melebihi jumlah tersedia ditolak `422` (error di `quantity`). Alat berjumlah 5 dengan 3 unit sedang dipinjam: minta 3 ditolak, minta 2 diterima. |
| AC-3 | **Aturan bisnis:** satu NIM paling banyak punya **2 peminjaman aktif**. Peminjaman ke-3 untuk NIM yang sama ditolak `422` (error di `borrower_nim`); setelah salah satu dikembalikan, NIM itu boleh meminjam lagi. |
| AC-4 | **Aturan bisnis:** alat berkondisi `rusak_berat` tidak boleh dipinjam, ditolak `422` (error di `item_id`), meskipun stoknya ada. |
| AC-5 | **Aturan bisnis:** `due_date` paling cepat hari ini dan paling lambat **7 hari** dari hari ini; di luar itu ditolak `422`. |
| AC-6 | `PATCH /api/loans/{id}/return` dijawab `200`, mengisi `returned_at`, dan stok tersedia kembali. Mengembalikan peminjaman yang sudah dikembalikan dijawab `409`; id yang tidak ada `404`. |
| AC-7 | Alat yang punya riwayat peminjaman tidak bisa dihapus: `DELETE /api/items/{id}` dijawab `409` dan alat tetap ada. |
| AC-8 | `GET /api/loans?status=active` hanya berisi peminjaman yang belum dikembalikan, terbaru dulu. |
