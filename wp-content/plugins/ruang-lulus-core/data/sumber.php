<?php

/**
 * Daftar awal situs resmi: [kunci kategori, nama, alamat].
 * Semuanya masuk sebagai "belum diperiksa" dan tidak tampil ke pengunjung sampai admin memeriksanya.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

return [
    ['asn', 'BKN', 'https://www.bkn.go.id/'],
    ['asn', 'SSCASN BKN', 'https://sscasn.bkn.go.id/'],
    ['asn', 'JDIH Kementerian PANRB', 'https://jdih.menpan.go.id/'],
    ['asn/sekolah-kedinasan', 'Portal Sekolah Kedinasan BKN', 'https://dikdin.bkn.go.id/'],
    ['scholarship/lpdp', 'LPDP', 'https://lpdp.kemenkeu.go.id/'],
    ['scholarship/australia-awards-scholarship', 'Australia Awards in Indonesia', 'https://www.australiaawardsindonesia.org/'],
    ['sekolah', 'Pusmendik (TKA)', 'https://pusmendik.kemdikbud.go.id/tka/'],
    ['kampus/utbk-snbt', 'Portal SNPMB', 'https://portal.snpmb.id/'],
    ['polri-tni', 'Penerimaan Polri', 'https://penerimaan.polri.go.id/'],
    ['polri-tni', 'Rekrutmen TNI', 'https://rekrutmen-tni.mil.id/'],
    ['karier/rekrutmen-bersama-bumn', 'Rekrutmen Bersama BUMN', 'https://rekrutmenbersama.fhcibumn.id/'],
    ['guru', 'Portal PPG', 'https://ppg.kemendikdasmen.go.id/'],
    ['bahasa', 'ETS TOEFL', 'https://www.ets.org/toefl.html'],
    ['bahasa', 'IELTS', 'https://ielts.org/'],
];
