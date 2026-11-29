# ERD — Peminjaman Alat Lab

```mermaid
erDiagram
    items ||--o{ loans : "dipinjam lewat"
    users ||--o{ loans : "dicatat oleh"

    items {
        bigint id PK
        varchar code UK "maks. 30"
        varchar name
        int quantity "unsigned, jumlah dimiliki"
        enum condition "baik | rusak_ringan | rusak_berat"
    }
    users {
        bigint id PK
        varchar email UK
    }
    loans {
        bigint id PK
        bigint item_id FK "NOT NULL, ON DELETE RESTRICT"
        bigint user_id FK "NOT NULL, laboran pencatat, ON DELETE RESTRICT"
        varchar borrower_name "NOT NULL, maks. 100"
        varchar borrower_nim "NOT NULL, maks. 20"
        int quantity "NOT NULL, unsigned"
        date due_date "NOT NULL"
        timestamp returned_at "NULL = masih dipinjam"
        timestamp created_at "waktu pinjam"
        timestamp updated_at
    }
```

Kolom `items` yang lain (`category`, `location`, `notes`, timestamp) tidak berubah dan tidak
ditampilkan di diagram.

## Tabel baru `loans`

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | |
| `item_id` | bigint unsigned, FK → `items.id` | tidak | `ON DELETE RESTRICT` |
| `user_id` | bigint unsigned, FK → `users.id` | tidak | laboran yang mencatat, `ON DELETE RESTRICT` |
| `borrower_name` | varchar(100) | tidak | nama mahasiswa |
| `borrower_nim` | varchar(20) | tidak | NIM mahasiswa |
| `quantity` | int unsigned | tidak | jumlah unit dipinjam |
| `due_date` | date | tidak | batas kembali |
| `returned_at` | timestamp | **ya** | `NULL` berarti peminjaman masih aktif |
| `created_at`, `updated_at` | timestamp | ya | `created_at` = waktu pinjam |

Indeks: `(borrower_nim, returned_at)` untuk menghitung pinjaman aktif per NIM, dan
`(item_id, returned_at)` untuk menghitung unit yang sedang dipinjam per alat.

## Relasi

- `items` 1 — N `loans`: satu alat bisa dipinjam berkali-kali; satu peminjaman tepat satu alat.
- `users` 1 — N `loans`: satu laboran mencatat banyak peminjaman.

## Aturan: di database atau di aplikasi

| Aturan | Ditegakkan di | Cara |
|---|---|---|
| Peminjaman harus menunjuk alat dan laboran yang ada | database | foreign key |
| Alat/laboran yang punya riwayat pinjam tidak bisa dihapus (AC-7) | database | `ON DELETE RESTRICT`; API mengecek lebih dulu agar menjawab `409`, bukan `500` |
| Nama, NIM, jumlah, dan batas kembali wajib ada | database | `NOT NULL` |
| Jumlah tidak negatif | database | `UNSIGNED` |
| Jumlah minimal 1 | database (MySQL) | `CHECK (quantity >= 1)`; SQLite untuk tes memakai validasi `min:1` |
| Status aktif/kembali | database | `returned_at` nullable, tidak ada kolom status terpisah yang bisa tidak sinkron |
| Jumlah ≤ stok tersedia (AC-2) | aplikasi | butuh `SUM` atas baris lain; dicek di dalam transaksi dengan `SELECT ... FOR UPDATE` pada baris alat |
| Maks. 2 pinjaman aktif per NIM (AC-3) | aplikasi | butuh `COUNT` atas baris lain; dicek di transaksi yang sama |
| Alat `rusak_berat` tidak boleh dipinjam (AC-4) | aplikasi | kondisi ada di tabel lain dan bisa berubah setelah pinjaman dibuat |
| `due_date` antara hari ini dan +7 hari (AC-5) | aplikasi | bergantung pada "hari ini", tidak bisa jadi `CHECK` yang deterministik |

Stok tersedia sengaja **tidak disimpan** sebagai kolom di `items`, supaya tidak bisa berbeda
dengan isi `loans`; nilainya dihitung `quantity − SUM(loans.quantity WHERE returned_at IS NULL)`.
