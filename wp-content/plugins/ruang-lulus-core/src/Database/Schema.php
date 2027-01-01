<?php

declare(strict_types=1);

namespace RuangLulus\Core\Database;

/**
 * Struktur tabel. Untuk menambah kolom: ubah definisi di bawah lalu naikkan VERSION.
 * dbDelta() hanya menambah, tidak pernah menghapus kolom atau data.
 */
final class Schema
{
    public const int VERSION = 25;

    private const string OPTION = 'rl_schema_version';

    public static function isOutdated(): bool
    {
        return (int) get_option(self::OPTION, 0) < self::VERSION;
    }

    public static function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();

        foreach (self::definitions() as $table => $columns) {
            $name = Table::from($table)->name();
            dbDelta("CREATE TABLE {$name} (\n{$columns}\n) {$charset};");
        }

        update_option(self::OPTION, self::VERSION);
    }

    /**
     * Semua kolom waktu disimpan dalam UTC. dbDelta mensyaratkan dua spasi setelah PRIMARY KEY.
     *
     * @return array<string, string>
     */
    private static function definitions(): array
    {
        return [
            Table::Sources->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
term_id bigint(20) unsigned NOT NULL DEFAULT 0,
name varchar(190) NOT NULL,
url varchar(500) NOT NULL,
note varchar(500) NOT NULL DEFAULT '',
needs_update tinyint(1) NOT NULL DEFAULT 0,
checked_at datetime DEFAULT NULL,
checked_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY term_id (term_id),
KEY checked_at (checked_at)",

            Table::Questions->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(40) NOT NULL,
term_id bigint(20) unsigned NOT NULL,
topic varchar(190) NOT NULL DEFAULT '',
indicator varchar(255) NOT NULL DEFAULT '',
grade varchar(20) NOT NULL DEFAULT '',
packet varchar(64) NOT NULL DEFAULT '',
level varchar(20) NOT NULL DEFAULT 'beginner',
type varchar(20) NOT NULL DEFAULT 'single',
body longtext NOT NULL,
image_id bigint(20) unsigned DEFAULT NULL,
audio_id bigint(20) unsigned DEFAULT NULL,
explanation longtext NOT NULL,
reference_year smallint(5) unsigned DEFAULT NULL,
source_id bigint(20) unsigned DEFAULT NULL,
source_name varchar(255) NOT NULL DEFAULT '',
source_url varchar(500) NOT NULL DEFAULT '',
source_note varchar(255) NOT NULL DEFAULT '',
origin varchar(190) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'draft',
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
verified_by bigint(20) unsigned DEFAULT NULL,
verified_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code),
KEY pool (term_id,status,level),
KEY packet (packet),
KEY status (status)",

            Table::QuestionOptions->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
question_id bigint(20) unsigned NOT NULL,
position tinyint(3) unsigned NOT NULL,
body text NOT NULL,
image_id bigint(20) unsigned DEFAULT NULL,
weight smallint(6) NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY question_position (question_id,position)",

            Table::QuestionRevisions->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
question_id bigint(20) unsigned NOT NULL,
editor_id bigint(20) unsigned NOT NULL DEFAULT 0,
action varchar(40) NOT NULL,
snapshot longtext NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY question_id (question_id)",

            Table::Exams->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
term_id bigint(20) unsigned NOT NULL,
slug varchar(190) NOT NULL,
title varchar(190) NOT NULL,
description text NOT NULL,
duration_minutes smallint(5) unsigned NOT NULL,
packet varchar(64) NOT NULL DEFAULT '',
min_tier tinyint(3) unsigned NOT NULL DEFAULT 0,
free_questions smallint(5) unsigned NOT NULL DEFAULT 0,
shuffle_questions tinyint(1) NOT NULL DEFAULT 1,
shuffle_options tinyint(1) NOT NULL DEFAULT 1,
wrong_penalty tinyint(3) unsigned NOT NULL DEFAULT 0,
reference_year smallint(5) unsigned DEFAULT NULL,
source_id bigint(20) unsigned DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'draft',
starts_at datetime DEFAULT NULL,
ends_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug),
KEY listing (status,term_id),
KEY starts_at (starts_at)",

            Table::ExamSections->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
exam_id bigint(20) unsigned NOT NULL,
term_id bigint(20) unsigned NOT NULL,
position tinyint(3) unsigned NOT NULL,
question_count smallint(5) unsigned NOT NULL,
passing_score smallint(5) unsigned DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY exam_position (exam_id,position)",

            // Satu baris per pengerjaan, jadi sesi yang sama tidak bisa menambah XP dua kali.
            Table::Experience->value => "attempt_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
points int(10) unsigned NOT NULL DEFAULT 0,
is_passed tinyint(1) NOT NULL DEFAULT 0,
earned_at datetime NOT NULL,
PRIMARY KEY  (attempt_id),
KEY user_id (user_id,earned_at),
KEY earned_at (earned_at)",

            Table::Badges->value => "user_id bigint(20) unsigned NOT NULL,
badge varchar(30) NOT NULL,
earned_at datetime NOT NULL,
PRIMARY KEY  (user_id,badge)",

            Table::Attempts->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
exam_id bigint(20) unsigned DEFAULT NULL,
term_id bigint(20) unsigned NOT NULL,
kind varchar(20) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'running',
question_count smallint(5) unsigned NOT NULL DEFAULT 0,
open_count smallint(5) unsigned DEFAULT NULL,
is_preview tinyint(1) NOT NULL DEFAULT 0,
snapshot text DEFAULT NULL,
score decimal(8,2) DEFAULT NULL,
max_score decimal(8,2) DEFAULT NULL,
started_at datetime NOT NULL,
deadline_at datetime DEFAULT NULL,
submitted_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
KEY user_history (user_id,status,submitted_at),
KEY exam_id (exam_id),
KEY overdue (status,deadline_at)",

            Table::AttemptAnswers->value => "attempt_id bigint(20) unsigned NOT NULL,
question_id bigint(20) unsigned NOT NULL,
section_term_id bigint(20) unsigned NOT NULL DEFAULT 0,
position smallint(5) unsigned NOT NULL,
option_order varchar(255) NOT NULL DEFAULT '',
option_id bigint(20) unsigned DEFAULT NULL,
response varchar(190) NOT NULL DEFAULT '',
is_doubtful tinyint(1) NOT NULL DEFAULT 0,
is_correct tinyint(1) DEFAULT NULL,
score smallint(6) DEFAULT NULL,
answered_at datetime DEFAULT NULL,
PRIMARY KEY  (attempt_id,question_id),
KEY question_id (question_id)",

            Table::Bookmarks->value => "user_id bigint(20) unsigned NOT NULL,
question_id bigint(20) unsigned NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (user_id,question_id),
KEY question_id (question_id)",

            // Biaya dalam sepersejuta dolar. Isi pertanyaan siswa sengaja tidak disimpan.
            Table::AssistantUses->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
task varchar(20) NOT NULL,
question_id bigint(20) unsigned DEFAULT NULL,
status varchar(10) NOT NULL,
model varchar(100) NOT NULL,
input_tokens int(10) unsigned NOT NULL DEFAULT 0,
output_tokens int(10) unsigned NOT NULL DEFAULT 0,
cost bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY user_created (user_id,created_at),
KEY created_at (created_at)",

            Table::AssistantAnswers->value => "hash char(64) NOT NULL,
body longtext NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (hash),
KEY created_at (created_at)",

            Table::Plans->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
slug varchar(100) NOT NULL,
name varchar(190) NOT NULL,
tier tinyint(3) unsigned NOT NULL,
duration_days smallint(5) unsigned NOT NULL,
price int(10) unsigned NOT NULL,
sale_price int(10) unsigned DEFAULT NULL,
is_all_access tinyint(1) NOT NULL DEFAULT 0,
is_active tinyint(1) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug)",

            Table::PlanScopes->value => "plan_id bigint(20) unsigned NOT NULL,
term_id bigint(20) unsigned NOT NULL,
PRIMARY KEY  (plan_id,term_id)",

            Table::Entitlements->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
plan_id bigint(20) unsigned DEFAULT NULL,
tier tinyint(3) unsigned NOT NULL,
term_id bigint(20) unsigned NOT NULL DEFAULT 0,
origin varchar(40) NOT NULL,
starts_at datetime NOT NULL,
ends_at datetime NOT NULL,
revoked_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY active_access (user_id,ends_at)",

            Table::Orders->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(20) NOT NULL,
user_id bigint(20) unsigned NOT NULL,
plan_id bigint(20) unsigned NOT NULL,
tier tinyint(3) unsigned NOT NULL,
term_id bigint(20) unsigned NOT NULL DEFAULT 0,
days smallint(5) unsigned NOT NULL,
ebook_id bigint(20) unsigned NOT NULL DEFAULT 0,
voucher_id bigint(20) unsigned NOT NULL DEFAULT 0,
campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
price int(10) unsigned NOT NULL,
discount int(10) unsigned NOT NULL DEFAULT 0,
amount int(10) unsigned NOT NULL,
method varchar(20) NOT NULL,
pay_url varchar(255) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'pending',
payer_name varchar(190) NOT NULL DEFAULT '',
note varchar(255) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
claimed_at datetime DEFAULT NULL,
decided_at datetime DEFAULT NULL,
decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY code (code),
KEY user_orders (user_id,status),
KEY voucher_id (voucher_id),
KEY campaign_id (campaign_id,status),
KEY status (status,created_at)",

            Table::Library->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
ebook_id bigint(20) unsigned NOT NULL,
origin varchar(40) NOT NULL,
downloads int(10) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
revoked_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY owner (user_id,ebook_id),
KEY ebook_id (ebook_id)",

            Table::Vouchers->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(20) NOT NULL,
kind varchar(10) NOT NULL,
value int(10) unsigned NOT NULL,
scope varchar(20) NOT NULL DEFAULT 'all',
quota int(10) unsigned NOT NULL DEFAULT 0,
starts_at datetime DEFAULT NULL,
ends_at datetime DEFAULT NULL,
is_active tinyint(1) NOT NULL DEFAULT 1,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code)",

            Table::Campaigns->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(40) NOT NULL,
name varchar(120) NOT NULL,
channel varchar(20) NOT NULL,
landing varchar(500) NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY code (code)",

            // Hanya jumlah per hari menurut zona waktu situs. Tidak ada catatan tentang siapa yang berkunjung.
            Table::CampaignDays->value => "campaign_id bigint(20) unsigned NOT NULL,
day date NOT NULL,
visits int(10) unsigned NOT NULL DEFAULT 0,
signups int(10) unsigned NOT NULL DEFAULT 0,
spend int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (campaign_id,day)",

            // Hanya jumlah per saluran per hari, tanpa catatan tentang siapa yang berkunjung.
            Table::Traffic->value => "channel varchar(10) NOT NULL,
day date NOT NULL,
visits int(10) unsigned NOT NULL DEFAULT 0,
visitors int(10) unsigned NOT NULL DEFAULT 0,
clicks int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (channel,day)",

            Table::Subscribers->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
email varchar(190) NOT NULL,
status varchar(10) NOT NULL DEFAULT 'pending',
created_at datetime NOT NULL,
confirmed_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY email (email),
KEY status (status,id)",

            Table::GuardianConsents->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL,
guardian_email varchar(190) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'pending',
policy_version varchar(40) NOT NULL DEFAULT '',
requested_at datetime NOT NULL,
decided_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY user_id (user_id)",

            Table::RateLimits->value => "bucket char(64) NOT NULL,
hits int(10) unsigned NOT NULL,
expires_at datetime NOT NULL,
PRIMARY KEY  (bucket),
KEY expires_at (expires_at)",

            Table::Requests->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
kind varchar(20) NOT NULL DEFAULT 'soal',
term_id bigint(20) unsigned NOT NULL DEFAULT 0,
message text NOT NULL,
reply_email varchar(190) NOT NULL DEFAULT '',
is_emailed tinyint(1) NOT NULL DEFAULT 0,
done_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY reply_email (reply_email),
KEY created_at (created_at)",

            Table::AuditLog->value => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
action varchar(60) NOT NULL,
object_type varchar(40) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
detail varchar(500) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY created_at (created_at)",
        ];
    }
}
