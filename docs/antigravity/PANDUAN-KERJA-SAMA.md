# Kerja Sama Antigravity (laptop Founder) dan Claude Code / Ciel (server TICorp)

## Pembagian tugas
| Antigravity | Ciel (Claude Code) |
|---|---|
| Tampilan dan UI/UX: TerasAkademi, frontend IOMS, website Tahada, TICorp Desktop/mobile | Operasional TICorp, tim agent, konten, pabrik render, cadangan |
| Animasi 2D adegan video (format HyperFrames) dan referensi visual | Naskah fase A, QC, render, persetujuan, jadwal tayang |
| Eksplorasi ide konten: masukkan ke menu **Ide Founder** di Office | Riset fakta (Bank Riset), tes, review keamanan, merge, rilis |

## Aturan main
1. Antigravity bekerja di cabang `antigravity/<topik>` dan membuka pull request. **Tidak pernah push ke `main`.**
2. Sebelum mulai, baca `CLAUDE.md` di repo; aturan di sana berlaku juga untuk Antigravity.
3. Laptop tidak menyimpan kunci SSH server atau `.env` produksi. Kode lewat GitHub; rilis lewat Ciel.
4. Konten: fakta hanya dari Bank Riset, tanpa 3D buatan kode, Veo masih ditahan, semua konten tetap lewat QC Mr. Doc dan persetujuan Founder.

## Cara menyambungkan Antigravity ke repo
1. Masuk GitHub dari terminal Antigravity: `gh auth login` (akun yang punya akses ke repo).
2. Klon repo, misalnya `git clone https://github.com/ysrgroup26/TerasAkademi.git`, lalu buka foldernya di Antigravity.
3. Buat cabang: `git switch -c antigravity/tampilan-mobile`.
4. Selesai: `git push -u origin antigravity/tampilan-mobile`, buka pull request, lalu kabari Ciel.

## Isi paket ini
- `BACA-DULU-TAMPILAN-MOBILE.md`: tugas merapikan tampilan HP TerasAkademi.
- `BACA-DULU-ANIMASI.md`: uji 2 adegan animasi Lift Otis (Zona Merah).
- `contoh-adegan/` + `contoh-hasil-pabrik.mp4`: contoh format animasi dan hasil render pabrik.
