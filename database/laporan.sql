-- R1
SELECT d.id_dosen, d.nama,
       COUNT(DISTINCT p.id_penugasan) AS jumlah_tugas,
       COUNT(DISTINCT v.id_sk) AS jumlah_sk
FROM dosen AS d
LEFT JOIN penugasan AS p
  ON p.id_dosen = d.id_dosen
 AND p.mulai_berlaku <= :akhir
 AND (p.akhir_berlaku IS NULL OR p.akhir_berlaku >= :awal)
LEFT JOIN dasar_penugasan AS dp ON dp.id_penugasan = p.id_penugasan
LEFT JOIN versi_sk AS v ON v.id_versi = dp.id_versi
GROUP BY d.id_dosen, d.nama
ORDER BY d.nama, d.id_dosen;

-- R2
SELECT u.id_unit, u.nama AS unit_penerbit,
       j.id_jenis_sk, j.nama AS jenis,
       COUNT(s.id_sk) AS jumlah_sk
FROM surat_keputusan AS s
JOIN unit AS u ON u.id_unit = s.id_unit_penerbit
JOIN jenis_sk AS j ON j.id_jenis_sk = s.id_jenis_sk
WHERE s.tgl_penetapan BETWEEN :awal AND :akhir
GROUP BY u.id_unit, u.nama, j.id_jenis_sk, j.nama
ORDER BY u.nama, j.nama, u.id_unit, j.id_jenis_sk;

-- R3
SELECT k.id_kelas, m.nama AS mata_kuliah,
       k.nama_kelas, k.kelompok,
       COUNT(DISTINCT j.id_jadwal) AS slot_mingguan,
       COUNT(DISTINCT t.id_pertemuan) AS pertemuan_selesai
FROM kelas_kuliah AS k
JOIN mata_kuliah AS m ON m.kode_mk = k.kode_mk
LEFT JOIN jadwal_mengajar AS j ON j.id_kelas = k.id_kelas
LEFT JOIN pertemuan_kuliah AS t
  ON t.id_jadwal = j.id_jadwal
 AND t.status_pelaksanaan = 'SELESAI'
WHERE k.id_periode = :id_semester
GROUP BY k.id_kelas, m.nama, k.nama_kelas, k.kelompok
ORDER BY m.nama, k.nama_kelas, k.kelompok, k.id_kelas;
