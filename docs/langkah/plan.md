# Plan — Langkah Kecil per Ide

Commit pembuka berisi dokumen ini bersama `PRD.md`, `erd.md`, dan `openapi.yaml`, sebelum ada
kode apa pun. Langkah 1–5 di bawah masing-masing menjadi **tepat satu commit**, dan nomor
langkahnya ditulis di akhir subjek commit, mis. `... (langkah 2)`.

## Langkah 1 — Tabel dan model
Migrasi `idea_milestones` (FK cascade, `UNIQUE(project_idea_id, title)`, `done_at` nullable),
model `IdeaMilestone`, relasi `ProjectIdea::milestones()`.
**Selesai jika:** `php artisan migrate:fresh` berhasil dan `php artisan test` (tes lama) tetap hijau.

## Langkah 2 — Tes acceptance criteria (merah)
`tests/Feature/IdeaMilestoneApiTest.php` berisi tes untuk AC 1–7 di `PRD.md`. Belum ada endpoint.
**Selesai jika:** tes baru **gagal** karena endpoint belum ada (404/405), bukan karena error
sintaks atau tabel hilang, dan tes lama tetap hijau. File tes ini tidak diubah lagi sesudahnya.

## Langkah 3 — Endpoint API (hijau)
Route, `IdeaMilestoneController` (index, store, update), FormRequest, dan `IdeaMilestoneResource`
sesuai `openapi.yaml`; batas 5 langkah terbuka dicek di transaksi dengan `lockForUpdate`.
**Selesai jika:** seluruh `php artisan test` hijau tanpa mengubah file tes langkah 2, dan
`git diff <sha-langkah-2> -- tests/Feature/IdeaMilestoneApiTest.php` kosong.

## Langkah 4 — Tampilan di frontend
Bagian "Langkah" di `IdeaCard.vue`: daftar dengan checkbox, input tambah langkah, pesan error 422
ditampilkan di bawah input; fungsi API baru di `src/api/ideas.js`.
**Selesai jika:** `npm run build` berhasil, dan lewat `docker compose up` pengguna bisa menambah,
mencentang, dan melihat penolakan langkah ke-6 dari browser tanpa error di console.

## Langkah 5 — Penghitung langkah di daftar ide
`GET /api/project-ideas` menyertakan `milestones_open` dan `milestones_total` (pakai
`withCount`, tanpa query per kartu), dan kartu menampilkan "Langkah 2/5" tanpa harus dibuka.
**Selesai jika:** tes lama dan tes langkah 2 tetap hijau, dan kartu di browser menampilkan angka
yang sama dengan isi daftar langkahnya.
