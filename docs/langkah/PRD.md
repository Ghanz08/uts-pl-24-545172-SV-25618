# PRD — Langkah Kecil per Ide

## Masalah
Ide di IdeaVault berhenti di status `spark` atau `brewing` karena terasa terlalu besar untuk
dimulai. Pemilik ide tidak punya tempat untuk memecah ide menjadi langkah konkret yang bisa
dicentang, jadi kemajuan tidak terlihat dan ide terlupakan.

## Penggunanya siapa
Mahasiswa yang sudah login dan menyimpan ide proyeknya sendiri di IdeaVault (satu akun = satu
pemilik ide). Ia membuka kartu idenya, menulis 3–5 langkah ("bikin repo", "desain tabel"), lalu
mencentang satu per satu. Pengguna lain tidak pernah melihat langkah milik orang lain.

## Out of scope
- Mengubah judul atau menghapus langkah (salah ketik cukup dicentang selesai).
- Mengurutkan ulang langkah (drag and drop); urutan = urutan dibuat.
- Tenggat per langkah, penanggung jawab, atau berbagi langkah ke pengguna lain.
- Mengubah status ide secara otomatis ketika semua langkah selesai.

## Acceptance criteria
1. `POST /api/project-ideas/{id}/milestones` dengan `{"title":"Bikin repo"}` pada ide milik sendiri
   menjawab **201**, langkah baru `is_done: false`, dan muncul di `GET .../milestones`.
2. **Aturan bisnis — maksimal 5 langkah terbuka:** jika ide sudah punya 5 langkah yang belum
   selesai, permintaan menambah langkah ke-6 ditolak **422** dengan error di field `title`.
   Langkah yang sudah dicentang selesai **tidak dihitung**, jadi setelah satu dicentang, langkah
   baru boleh ditambah lagi (201).
3. **Aturan bisnis — batas yang sama saat membuka lagi:** `PATCH .../milestones/{mid}` dengan
   `{"is_done": false}` untuk langkah yang sudah selesai ditolak **422** jika ide sudah punya 5
   langkah terbuka.
4. **Aturan bisnis — ide yang sudah ditutup:** ide berstatus `shipped` atau `shelved` tidak bisa
   ditambah langkah baru (**422**), tetapi langkah lamanya tetap bisa dicentang (200).
5. Judul langkah yang sama persis pada ide yang sama ditolak **422** (bukan 500). Judul yang sama
   pada ide lain diterima (201).
6. Langkah pada ide milik pengguna lain menjawab **404** untuk GET, POST, dan PATCH; tanpa token
   menjawab **401**.
7. `PATCH` dengan `{"is_done": true}` menjawab **200**, `is_done: true`, dan `done_at` terisi waktu
   pencentangan; `{"is_done": false}` mengosongkan `done_at` kembali.
