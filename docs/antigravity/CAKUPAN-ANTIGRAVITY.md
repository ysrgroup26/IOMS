# Cakupan Kerja Antigravity (ditetapkan Founder, 29 Nov 2026)

Antigravity boleh mengerjakan semua **tampilan** dan **konten**. Yang tidak boleh: **backend** dan **cabang `main`**.

## Boleh
| Repo | Yang boleh diubah |
|---|---|
| `TerasAkademi` | Website publik, dashboard (beranda, peserta didik, jadwal, penilaian, keuangan, dll.), tampilan mobile: komponen `src/components/**`, tampilan halaman `src/app/**/page.tsx` dan `layout.tsx`, CSS/Tailwind, ikon, gambar |
| `tahada-website` | Seluruh tampilan website Tahada |
| `IOMS` | Tampilan frontend saja |
| `tahada-ticorp` | Konten: template visual `ticorp-core/media/templates/**`, animasi `ticorp-core/media/animasi/**`, brand kit `ticorp-core/media/brand-kit/**`, draf naskah `docs/naskah/**`, adegan animasi uji `docs/antigravity/**` |

## Tidak boleh
- Push, merge, atau rebase ke `main`. `main` = produksi dan dirilis hanya oleh Ciel.
- Backend: route API (`src/app/api/**`), server action, `lib/` otorisasi/keamanan, `prisma/` (schema, migrasi, seed produksi), mesin Python `ticorp-core/ticorp_core/**`, `policy/`, `docker-compose`, Dockerfile, CI, `.env`.
- Data pelanggan, kunci, token, atau `.env` produksi. Jalankan lokal dengan data contoh.
- Menerbitkan konten. Konten tetap lewat QC Mr. Doc dan persetujuan Founder; fakta hanya dari Bank Riset; tanpa 3D buatan kode.

Kalau perbaikan tampilan ternyata butuh perubahan backend, **berhenti** dan tulis kebutuhannya di deskripsi PR; Ciel yang mengerjakan bagian backend.

## Cara kerja
1. Selalu di cabang `antigravity/<topik>` (buat dari `antigravity/mulai` atau `main`).
2. Satu PR per kelompok pekerjaan, dengan tangkapan layar sebelum/sesudah.
3. Tes/lint repo harus lulus sebelum PR. Ciel memeriksa, menguji, merge, dan merilis.
