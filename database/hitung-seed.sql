-- Jalankan setelah mengimpor skema dan seed ke basis data kosong.
SELECT 'dosen' AS nama_tabel, COUNT(*) AS jumlah FROM dosen
UNION ALL
SELECT 'unit' AS nama_tabel, COUNT(*) AS jumlah FROM unit
UNION ALL
SELECT 'periode' AS nama_tabel, COUNT(*) AS jumlah FROM periode
UNION ALL
SELECT 'jenis_sk' AS nama_tabel, COUNT(*) AS jumlah FROM jenis_sk
UNION ALL
SELECT 'surat_keputusan' AS nama_tabel, COUNT(*) AS jumlah FROM surat_keputusan
UNION ALL
SELECT 'versi_sk' AS nama_tabel, COUNT(*) AS jumlah FROM versi_sk
UNION ALL
SELECT 'kegiatan' AS nama_tabel, COUNT(*) AS jumlah FROM kegiatan
UNION ALL
SELECT 'peran_tugas' AS nama_tabel, COUNT(*) AS jumlah FROM peran_tugas
UNION ALL
SELECT 'penugasan' AS nama_tabel, COUNT(*) AS jumlah FROM penugasan
UNION ALL
SELECT 'mata_kuliah' AS nama_tabel, COUNT(*) AS jumlah FROM mata_kuliah
UNION ALL
SELECT 'kelas_kuliah' AS nama_tabel, COUNT(*) AS jumlah FROM kelas_kuliah
UNION ALL
SELECT 'ruang' AS nama_tabel, COUNT(*) AS jumlah FROM ruang
UNION ALL
SELECT 'jadwal_mengajar' AS nama_tabel, COUNT(*) AS jumlah FROM jadwal_mengajar
UNION ALL
SELECT 'pertemuan_kuliah' AS nama_tabel, COUNT(*) AS jumlah FROM pertemuan_kuliah
UNION ALL
SELECT 'bukti_kegiatan' AS nama_tabel, COUNT(*) AS jumlah FROM bukti_kegiatan
UNION ALL
SELECT 'laporan_kinerja' AS nama_tabel, COUNT(*) AS jumlah FROM laporan_kinerja
UNION ALL
SELECT 'pemeriksaan_laporan' AS nama_tabel, COUNT(*) AS jumlah FROM pemeriksaan_laporan
UNION ALL
SELECT 'catatan_perbaikan' AS nama_tabel, COUNT(*) AS jumlah FROM catatan_perbaikan
UNION ALL
SELECT 'pengajuan_koreksi' AS nama_tabel, COUNT(*) AS jumlah FROM pengajuan_koreksi
UNION ALL
SELECT 'tanggapan_koreksi' AS nama_tabel, COUNT(*) AS jumlah FROM tanggapan_koreksi
UNION ALL
SELECT 'afiliasi_dosen' AS nama_tabel, COUNT(*) AS jumlah FROM afiliasi_dosen
UNION ALL
SELECT 'penyelenggara_kegiatan' AS nama_tabel, COUNT(*) AS jumlah FROM penyelenggara_kegiatan
UNION ALL
SELECT 'distribusi_sk' AS nama_tabel, COUNT(*) AS jumlah FROM distribusi_sk
UNION ALL
SELECT 'dasar_penugasan' AS nama_tabel, COUNT(*) AS jumlah FROM dasar_penugasan
UNION ALL
SELECT 'alokasi_mengajar' AS nama_tabel, COUNT(*) AS jumlah FROM alokasi_mengajar
UNION ALL
SELECT 'pelaksana_pertemuan' AS nama_tabel, COUNT(*) AS jumlah FROM pelaksana_pertemuan
UNION ALL
SELECT 'bukti_penugasan' AS nama_tabel, COUNT(*) AS jumlah FROM bukti_penugasan
UNION ALL
SELECT 'isi_laporan' AS nama_tabel, COUNT(*) AS jumlah FROM isi_laporan
UNION ALL
SELECT 'lampiran_laporan' AS nama_tabel, COUNT(*) AS jumlah FROM lampiran_laporan
UNION ALL
SELECT 'rincian_koreksi' AS nama_tabel, COUNT(*) AS jumlah FROM rincian_koreksi
UNION ALL
SELECT 'akun' AS nama_tabel, COUNT(*) AS jumlah FROM akun;
