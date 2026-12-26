# ERD — Langkah Kecil per Ide

```mermaid
erDiagram
    users ||--o{ project_ideas : "memiliki"
    project_ideas ||--o{ idea_milestones : "dipecah menjadi"

    project_ideas {
        bigint id PK
        bigint user_id FK
        varchar status "spark|brewing|building|shipped|shelved"
    }
    idea_milestones {
        bigint id PK
        bigint project_idea_id FK "NOT NULL, ON DELETE CASCADE"
        varchar title "NOT NULL, max 120"
        timestamp done_at "NULL = belum selesai"
        timestamp created_at
        timestamp updated_at
    }
```

## Tabel `idea_milestones`

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | auto increment |
| `project_idea_id` | bigint unsigned, FK → `project_ideas.id` | tidak | `ON DELETE CASCADE`: ide dihapus, langkahnya ikut terhapus |
| `title` | varchar(120) | tidak | judul langkah |
| `done_at` | timestamp | **ya** | `NULL` = belum selesai; terisi = waktu dicentang |
| `created_at`, `updated_at` | timestamp | ya | timestamp Laravel |

Indeks: `UNIQUE (project_idea_id, title)`; indeks FK dari `foreignId()->constrained()`.

Relasi: satu `project_ideas` punya nol atau banyak `idea_milestones`; satu langkah milik tepat
satu ide. Kepemilikan pengguna diturunkan dari ide (`project_ideas.user_id`), tidak diduplikasi.

`done_at` dipilih daripada boolean `is_done`: satu kolom menjawab "sudah selesai?" sekaligus
"kapan?", dan `is_done` di API cukup dihitung dari `done_at !== null`.

## Siapa menegakkan aturan apa

| Aturan | Database | Aplikasi |
|---|---|---|
| Langkah wajib punya ide yang ada | FK `NOT NULL` + constraint | — |
| Ide dihapus → langkahnya ikut | `ON DELETE CASCADE` | — |
| Judul wajib, maks 120 karakter | `NOT NULL`, `varchar(120)` | validasi `required|max:120` agar jawabannya 422 |
| Judul unik per ide | `UNIQUE (project_idea_id, title)` | `Rule::unique` agar jawabannya 422, bukan 500 |
| Maks 5 langkah terbuka per ide | tidak bisa (butuh hitung baris lain) | dicek di transaksi dengan `lockForUpdate` pada baris ide |
| Ide `shipped`/`shelved` tidak bisa ditambah | tidak bisa (status ada di tabel lain) | dicek di controller |
| Hanya pemilik ide yang bisa akses | — | `findOwned()` → 404 |
