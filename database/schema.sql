SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
SET time_zone = '+00:00';

CREATE TABLE dosen (
    id_dosen INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (aktif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE unit (
    id_unit INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL,
    jenis_unit VARCHAR(80) NOT NULL,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (nama, jenis_unit),
    CHECK (aktif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE periode (
    id_periode INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL UNIQUE,
    jenis_periode VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tgl_awal DATE NOT NULL,
    tgl_akhir DATE NOT NULL,
    INDEX idx_periode_jenis_tanggal (jenis_periode, tgl_awal, tgl_akhir),
    CHECK (jenis_periode IN ('SEMESTER', 'TAHUNAN')),
    CHECK (tgl_akhir >= tgl_awal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE jenis_sk (
    id_jenis_sk INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL UNIQUE,
    uraian TEXT,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (aktif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE surat_keputusan (
    id_sk INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_unit_penerbit INT UNSIGNED NOT NULL,
    id_jenis_sk INT UNSIGNED NOT NULL,
    nomor_sk VARCHAR(120) NOT NULL,
    tgl_penetapan DATE NOT NULL,
    perihal VARCHAR(200) NOT NULL,
    UNIQUE (id_unit_penerbit, nomor_sk),
    INDEX idx_sk_jenis_tanggal (id_jenis_sk, tgl_penetapan),
    FOREIGN KEY (id_unit_penerbit) REFERENCES unit (id_unit) ON DELETE RESTRICT,
    FOREIGN KEY (id_jenis_sk) REFERENCES jenis_sk (id_jenis_sk) ON DELETE RESTRICT,
    CHECK (CHAR_LENGTH(TRIM(nomor_sk)) > 0 AND CHAR_LENGTH(nomor_sk) = CHAR_LENGTH(TRIM(nomor_sk)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE versi_sk (
    id_versi INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_sk INT UNSIGNED NOT NULL,
    no_versi SMALLINT UNSIGNED NOT NULL,
    status_versi VARCHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    diunggah_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    catatan TEXT,
    kunci_file VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    nama_asli VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    ukuran_byte INT UNSIGNED NOT NULL,
    aktif_sk INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status_versi = 'AKTIF' THEN id_sk END) VIRTUAL,
    UNIQUE (id_sk, no_versi),
    UNIQUE (aktif_sk),
    FOREIGN KEY (id_sk) REFERENCES surat_keputusan (id_sk) ON DELETE RESTRICT,
    CHECK (no_versi > 0),
    CHECK (status_versi IN ('AKTIF', 'ARSIP')),
    CHECK (mime = 'application/pdf' AND ukuran_byte BETWEEN 1 AND 5242880)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE kegiatan (
    id_kegiatan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL,
    jenis_kegiatan VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tgl_mulai DATE NOT NULL,
    tgl_selesai DATE,
    CHECK (jenis_kegiatan IN ('MENGAJAR', 'NONMENGAJAR')),
    CHECK (tgl_selesai IS NULL OR tgl_selesai >= tgl_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE peran_tugas (
    id_peran INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL UNIQUE,
    uraian TEXT,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (aktif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE penugasan (
    id_penugasan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_dosen INT UNSIGNED NOT NULL,
    id_kegiatan INT UNSIGNED NOT NULL,
    id_peran INT UNSIGNED NOT NULL,
    id_periode INT UNSIGNED NOT NULL,
    uraian TEXT NOT NULL,
    mulai_berlaku DATE NOT NULL,
    akhir_berlaku DATE,
    status VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INDEX idx_penugasan_dosen_mulai (id_dosen, mulai_berlaku),
    FOREIGN KEY (id_dosen) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    FOREIGN KEY (id_kegiatan) REFERENCES kegiatan (id_kegiatan) ON DELETE RESTRICT,
    FOREIGN KEY (id_peran) REFERENCES peran_tugas (id_peran) ON DELETE RESTRICT,
    FOREIGN KEY (id_periode) REFERENCES periode (id_periode) ON DELETE RESTRICT,
    CHECK (status IN ('BERLAKU', 'DIAKHIRI')),
    CHECK (akhir_berlaku IS NULL OR akhir_berlaku >= mulai_berlaku),
    CHECK (status <> 'DIAKHIRI' OR akhir_berlaku IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE mata_kuliah (
    kode_mk VARCHAR(20) PRIMARY KEY,
    nama VARCHAR(200) NOT NULL,
    sks TINYINT UNSIGNED NOT NULL,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (sks > 0),
    CHECK (aktif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE kelas_kuliah (
    id_kelas INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode_mk VARCHAR(20) NOT NULL,
    id_periode INT UNSIGNED NOT NULL,
    nama_kelas VARCHAR(200) NOT NULL,
    kelompok VARCHAR(80) NOT NULL,
    UNIQUE (kode_mk, id_periode, nama_kelas, kelompok),
    FOREIGN KEY (kode_mk) REFERENCES mata_kuliah (kode_mk) ON DELETE RESTRICT,
    FOREIGN KEY (id_periode) REFERENCES periode (id_periode) ON DELETE RESTRICT,
    CHECK (CHAR_LENGTH(TRIM(kelompok)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE ruang (
    id_ruang INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL,
    gedung VARCHAR(200) NOT NULL,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (gedung, nama),
    CHECK (aktif IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE jadwal_mengajar (
    id_jadwal INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_kelas INT UNSIGNED NOT NULL,
    id_ruang INT UNSIGNED,
    hari TINYINT UNSIGNED NOT NULL,
    jam_mulai TIME NOT NULL,
    jam_selesai TIME NOT NULL,
    moda VARCHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tautan VARCHAR(1024),
    INDEX idx_jadwal_kelas_hari (id_kelas, hari, jam_mulai),
    INDEX idx_jadwal_ruang_hari (id_ruang, hari, jam_mulai),
    FOREIGN KEY (id_kelas) REFERENCES kelas_kuliah (id_kelas) ON DELETE RESTRICT,
    FOREIGN KEY (id_ruang) REFERENCES ruang (id_ruang) ON DELETE RESTRICT,
    CHECK (hari BETWEEN 1 AND 7),
    CHECK (jam_mulai >= '00:00:00' AND jam_selesai <= '23:59:59' AND jam_selesai > jam_mulai),
    CHECK (
        (moda = 'LURING' AND id_ruang IS NOT NULL AND tautan IS NULL)
        OR (moda = 'DARING' AND id_ruang IS NULL AND tautan IS NOT NULL AND tautan LIKE 'https://_%')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE pertemuan_kuliah (
    id_pertemuan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_jadwal INT UNSIGNED NOT NULL,
    tgl_aktual DATE NOT NULL,
    topik VARCHAR(200) NOT NULL,
    status_pelaksanaan VARCHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UNIQUE (id_jadwal, tgl_aktual),
    FOREIGN KEY (id_jadwal) REFERENCES jadwal_mengajar (id_jadwal) ON DELETE RESTRICT,
    CHECK (status_pelaksanaan IN ('BERLANGSUNG', 'SELESAI'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE bukti_kegiatan (
    id_bukti INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_pengunggah INT UNSIGNED NOT NULL,
    judul VARCHAR(200) NOT NULL,
    tgl_kegiatan DATE NOT NULL,
    kunci_file VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    nama_asli VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    ukuran_byte INT UNSIGNED NOT NULL,
    FOREIGN KEY (id_pengunggah) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    CHECK (mime IN ('application/pdf', 'image/jpeg', 'image/png') AND ukuran_byte BETWEEN 1 AND 5242880)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE laporan_kinerja (
    id_laporan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_dosen INT UNSIGNED NOT NULL,
    id_periode INT UNSIGNED NOT NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diajukan_pada DATETIME,
    status VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    putaran_terkini SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE (id_dosen, id_periode),
    INDEX idx_laporan_status_periode (status, id_periode),
    FOREIGN KEY (id_dosen) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    FOREIGN KEY (id_periode) REFERENCES periode (id_periode) ON DELETE RESTRICT,
    CHECK (status IN ('DRAF', 'DIAJUKAN', 'DIPERIKSA', 'REVISI', 'DISETUJUI')),
    CHECK (
        (status = 'DRAF' AND putaran_terkini = 0 AND diajukan_pada IS NULL)
        OR (status <> 'DRAF' AND putaran_terkini > 0 AND diajukan_pada IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE pemeriksaan_laporan (
    id_pemeriksaan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_laporan INT UNSIGNED NOT NULL,
    id_pemeriksa INT UNSIGNED NOT NULL,
    putaran SMALLINT UNSIGNED NOT NULL,
    ditugaskan_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    selesai_pada DATETIME,
    hasil VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin,
    komentar TEXT,
    terbuka_laporan INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN selesai_pada IS NULL THEN id_laporan END) VIRTUAL,
    UNIQUE (id_laporan, putaran),
    UNIQUE (terbuka_laporan),
    FOREIGN KEY (id_laporan) REFERENCES laporan_kinerja (id_laporan) ON DELETE RESTRICT,
    FOREIGN KEY (id_pemeriksa) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    CHECK (putaran > 0),
    CHECK (
        (selesai_pada IS NULL AND hasil IS NULL)
        OR (selesai_pada IS NOT NULL AND hasil IS NOT NULL AND hasil IN ('REVISI', 'DISETUJUI'))
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE catatan_perbaikan (
    id_catatan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_pemeriksaan INT UNSIGNED NOT NULL,
    bagian VARCHAR(200) NOT NULL,
    uraian TEXT NOT NULL,
    jawaban TEXT,
    status_tindak_lanjut VARCHAR(11) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    FOREIGN KEY (id_pemeriksaan) REFERENCES pemeriksaan_laporan (id_pemeriksaan) ON DELETE RESTRICT,
    CHECK (status_tindak_lanjut IN ('TERBUKA', 'DITANGGAPI')),
    CHECK (status_tindak_lanjut <> 'DITANGGAPI' OR (jawaban IS NOT NULL AND CHAR_LENGTH(TRIM(jawaban)) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE pengajuan_koreksi (
    id_koreksi INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_dosen INT UNSIGNED NOT NULL,
    id_versi INT UNSIGNED NOT NULL,
    uraian TEXT NOT NULL,
    diajukan_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    alasan_akhir VARCHAR(2000),
    INDEX idx_koreksi_status_waktu (status, diajukan_pada),
    FOREIGN KEY (id_dosen) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    FOREIGN KEY (id_versi) REFERENCES versi_sk (id_versi) ON DELETE RESTRICT,
    CHECK (status IN ('DIAJUKAN', 'DIPROSES', 'SELESAI', 'DITOLAK')),
    CHECK (
        (status IN ('DIAJUKAN', 'DIPROSES') AND alasan_akhir IS NULL)
        OR (status IN ('SELESAI', 'DITOLAK') AND alasan_akhir IS NOT NULL AND CHAR_LENGTH(TRIM(alasan_akhir)) > 0)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE tanggapan_koreksi (
    id_tanggapan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_koreksi INT UNSIGNED NOT NULL,
    id_unit INT UNSIGNED NOT NULL,
    ditanggapi_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    isi TEXT NOT NULL,
    FOREIGN KEY (id_koreksi) REFERENCES pengajuan_koreksi (id_koreksi) ON DELETE RESTRICT,
    FOREIGN KEY (id_unit) REFERENCES unit (id_unit) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE afiliasi_dosen (
    id_dosen INT UNSIGNED NOT NULL,
    id_unit INT UNSIGNED NOT NULL,
    mulai DATE NOT NULL,
    selesai DATE,
    PRIMARY KEY (id_dosen, id_unit),
    INDEX idx_afiliasi_unit_dosen (id_unit, id_dosen),
    FOREIGN KEY (id_dosen) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    FOREIGN KEY (id_unit) REFERENCES unit (id_unit) ON DELETE RESTRICT,
    CHECK (selesai IS NULL OR selesai >= mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE penyelenggara_kegiatan (
    id_kegiatan INT UNSIGNED NOT NULL,
    id_unit INT UNSIGNED NOT NULL,
    peran_unit VARCHAR(200) NOT NULL,
    PRIMARY KEY (id_kegiatan, id_unit),
    INDEX idx_penyelenggara_unit_kegiatan (id_unit, id_kegiatan),
    FOREIGN KEY (id_kegiatan) REFERENCES kegiatan (id_kegiatan) ON DELETE RESTRICT,
    FOREIGN KEY (id_unit) REFERENCES unit (id_unit) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE distribusi_sk (
    id_versi INT UNSIGNED NOT NULL,
    id_dosen INT UNSIGNED NOT NULL,
    dibagikan_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dibuka_pada DATETIME,
    PRIMARY KEY (id_versi, id_dosen),
    INDEX idx_distribusi_dosen_versi (id_dosen, id_versi),
    FOREIGN KEY (id_versi) REFERENCES versi_sk (id_versi) ON DELETE RESTRICT,
    FOREIGN KEY (id_dosen) REFERENCES dosen (id_dosen) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE dasar_penugasan (
    id_versi INT UNSIGNED NOT NULL,
    id_penugasan INT UNSIGNED NOT NULL,
    jenis_rujukan VARCHAR(9) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (id_versi, id_penugasan),
    INDEX idx_dasar_penugasan_versi (id_penugasan, id_versi),
    FOREIGN KEY (id_versi) REFERENCES versi_sk (id_versi) ON DELETE RESTRICT,
    FOREIGN KEY (id_penugasan) REFERENCES penugasan (id_penugasan) ON DELETE RESTRICT,
    CHECK (jenis_rujukan IN ('AWAL', 'PERUBAHAN'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE alokasi_mengajar (
    id_penugasan INT UNSIGNED NOT NULL,
    id_jadwal INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_penugasan, id_jadwal),
    INDEX idx_alokasi_jadwal_tugas (id_jadwal, id_penugasan),
    FOREIGN KEY (id_penugasan) REFERENCES penugasan (id_penugasan) ON DELETE RESTRICT,
    FOREIGN KEY (id_jadwal) REFERENCES jadwal_mengajar (id_jadwal) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE pelaksana_pertemuan (
    id_pertemuan INT UNSIGNED NOT NULL,
    id_penugasan INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_pertemuan, id_penugasan),
    FOREIGN KEY (id_pertemuan) REFERENCES pertemuan_kuliah (id_pertemuan) ON DELETE RESTRICT,
    FOREIGN KEY (id_penugasan) REFERENCES penugasan (id_penugasan) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE bukti_penugasan (
    id_bukti INT UNSIGNED NOT NULL,
    id_penugasan INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_bukti, id_penugasan),
    INDEX idx_bukti_penugasan_bukti (id_penugasan, id_bukti),
    FOREIGN KEY (id_bukti) REFERENCES bukti_kegiatan (id_bukti) ON DELETE RESTRICT,
    FOREIGN KEY (id_penugasan) REFERENCES penugasan (id_penugasan) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE isi_laporan (
    id_laporan INT UNSIGNED NOT NULL,
    id_penugasan INT UNSIGNED NOT NULL,
    uraian_capaian TEXT NOT NULL,
    PRIMARY KEY (id_laporan, id_penugasan),
    FOREIGN KEY (id_laporan) REFERENCES laporan_kinerja (id_laporan) ON DELETE RESTRICT,
    FOREIGN KEY (id_penugasan) REFERENCES penugasan (id_penugasan) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE lampiran_laporan (
    id_laporan INT UNSIGNED NOT NULL,
    id_bukti INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_laporan, id_bukti),
    FOREIGN KEY (id_laporan) REFERENCES laporan_kinerja (id_laporan) ON DELETE RESTRICT,
    FOREIGN KEY (id_bukti) REFERENCES bukti_kegiatan (id_bukti) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE rincian_koreksi (
    id_koreksi INT UNSIGNED NOT NULL,
    id_penugasan INT UNSIGNED NOT NULL,
    perubahan_diminta TEXT NOT NULL,
    PRIMARY KEY (id_koreksi, id_penugasan),
    FOREIGN KEY (id_koreksi) REFERENCES pengajuan_koreksi (id_koreksi) ON DELETE RESTRICT,
    FOREIGN KEY (id_penugasan) REFERENCES penugasan (id_penugasan) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE akun (
    id_akun INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    peran_akses VARCHAR(9) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    aktif BOOLEAN NOT NULL DEFAULT TRUE,
    id_dosen INT UNSIGNED UNIQUE,
    id_unit_pengelola INT UNSIGNED,
    FOREIGN KEY (id_dosen) REFERENCES dosen (id_dosen) ON DELETE RESTRICT,
    FOREIGN KEY (id_unit_pengelola) REFERENCES unit (id_unit) ON DELETE RESTRICT,
    CHECK (aktif IN (0, 1)),
    CHECK (CAST(username AS BINARY) = CAST(LOWER(TRIM(username)) AS BINARY) AND CHAR_LENGTH(username) > 0),
    CHECK (
        (peran_akses = 'DOSEN' AND id_dosen IS NOT NULL AND id_unit_pengelola IS NULL)
        OR (peran_akses = 'PENGELOLA' AND id_dosen IS NULL AND id_unit_pengelola IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
