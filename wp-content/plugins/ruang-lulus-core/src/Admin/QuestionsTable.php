<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Support\Time;
use WP_List_Table;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

final class QuestionsTable extends WP_List_Table
{
    public function __construct()
    {
        parent::__construct(['singular' => 'soal', 'plural' => 'soal', 'ajax' => false]);
    }

    /** @return array{term_id: int, level: string, status: string, packet: string, search: string} */
    public static function filters(): array
    {
        return [
            'term_id' => absint($_REQUEST['kategori'] ?? 0),
            'level' => Level::tryFrom(sanitize_key(wp_unslash($_REQUEST['level'] ?? '')))->value ?? '',
            'status' => QuestionStatus::tryFrom(sanitize_key(wp_unslash($_REQUEST['status'] ?? '')))->value ?? '',
            'packet' => sanitize_title(wp_unslash($_REQUEST['paket'] ?? '')),
            'search' => sanitize_text_field(wp_unslash($_REQUEST['s'] ?? '')),
        ];
    }

    #[\Override]
    public function get_columns(): array
    {
        return [
            'cb' => '<input type="checkbox">',
            'body' => 'Soal',
            'term' => 'Kategori',
            'level' => 'Level',
            'packet' => 'Paket',
            'status' => 'Status',
            'updated' => 'Diubah',
        ];
    }

    #[\Override]
    public function prepare_items(): void
    {
        $result = QuestionRepository::search(self::filters(), $this->get_pagenum());
        $this->items = $result['items'];
        $this->_column_headers = [$this->get_columns(), [], [], 'body'];
        $this->set_pagination_args(['total_items' => $result['total'], 'per_page' => QuestionRepository::PER_PAGE]);
    }

    #[\Override]
    protected function get_bulk_actions(): array
    {
        // Verifikasi sengaja tidak ada di sini: setiap soal harus dibaca satu per satu lewat Tinjau Soal.
        $actions = [
            QuestionStatus::InReview->value => 'Ajukan untuk ditinjau',
            QuestionStatus::NeedsUpdate->value => 'Tandai perlu diperbarui',
        ];

        return Capability::VerifyContent->allowed()
            ? [QuestionStatus::Published->value => 'Terbitkan yang terverifikasi', ...$actions, QuestionStatus::Archived->value => 'Arsipkan']
            : $actions;
    }

    #[\Override]
    protected function get_views(): array
    {
        $current = self::filters()['status'];
        $counts = QuestionRepository::countByStatus();
        $link = static fn (string $status, string $label, int $total): string => sprintf(
            '<a href="%s"%s>%s <span class="count">(%s)</span></a>',
            esc_url(Menu::url('rl-soal', $status !== '' ? ['status' => $status] : [])),
            $status === $current ? ' class="current" aria-current="page"' : '',
            esc_html($label),
            esc_html(number_format_i18n($total)),
        );
        $views = ['semua' => $link('', 'Semua', array_sum($counts))];

        foreach (QuestionStatus::cases() as $status) {
            $views[$status->value] = $link($status->value, $status->label(), $counts[$status->value] ?? 0);
        }

        return $views;
    }

    #[\Override]
    protected function extra_tablenav($which): void
    {
        if ($which !== 'top') {
            return;
        }

        $filters = self::filters();
        echo '<div class="alignleft actions"><label class="screen-reader-text" for="rl-saring-kategori">Kategori</label>';
        wp_dropdown_categories([
            'taxonomy' => CategoryTaxonomy::NAME,
            'name' => 'kategori',
            'id' => 'rl-saring-kategori',
            'hide_empty' => false,
            'hierarchical' => true,
            'selected' => $filters['term_id'],
            'show_option_all' => 'Semua kategori',
        ]);
        echo '<label class="screen-reader-text" for="rl-saring-level">Level</label><select name="level" id="rl-saring-level"><option value="">Semua level</option>';

        foreach (Level::cases() as $level) {
            printf('<option value="%s"%s>%s</option>', esc_attr($level->value), selected($filters['level'], $level->value, false), esc_html($level->label()));
        }

        echo '</select><label class="screen-reader-text" for="rl-saring-paket">Paket</label><select name="paket" id="rl-saring-paket"><option value="">Semua paket</option>';

        foreach (QuestionRepository::packets() as $packet) {
            printf('<option value="%1$s"%2$s>%1$s</option>', esc_attr($packet), selected($filters['packet'], $packet, false));
        }

        echo '</select>';
        submit_button('Saring', '', 'filter_action', false);
        echo ' ';
        submit_button('Ekspor CSV', '', 'ekspor', false);
        echo '</div>';
    }

    #[\Override]
    public function no_items(): void
    {
        echo 'Tidak ada soal pada daftar ini.';
    }

    /** @param object $item */
    #[\Override]
    protected function column_cb($item): string
    {
        return sprintf(
            '<label class="screen-reader-text" for="rl-soal-%1$d">Pilih %2$s</label><input type="checkbox" name="soal[]" id="rl-soal-%1$d" value="%1$d">',
            $item->id,
            esc_attr($item->code),
        );
    }

    /** @param object $item */
    #[\Override]
    protected function column_default($item, $column_name): string
    {
        return esc_html(match ($column_name) {
            'term' => get_term((int) $item->term_id)->name ?? 'Kategori terhapus',
            'level' => Level::tryFrom($item->level)?->label() ?? $item->level,
            'status' => QuestionStatus::from($item->status)->label(),
            'updated' => Time::show($item->updated_at, 'j M Y'),
            default => '',
        });
    }

    protected function column_body(object $item): string
    {
        $url = Menu::url('rl-soal', ['tampil' => 'ubah', 'id' => $item->id]);

        return sprintf(
            '<strong><a class="row-title" href="%s">%s</a></strong><p>%s</p>%s',
            esc_url($url),
            esc_html($item->code . ($item->topic !== '' ? " · {$item->topic}" : '')),
            esc_html(QuestionHtml::excerpt($item->body, 22)),
            $this->row_actions([
                'edit' => sprintf('<a href="%s">Ubah</a>', esc_url($url)),
                'view' => sprintf('<a href="%s">Lihat dan tinjau</a>', esc_url(Menu::url('rl-tinjau', ['id' => $item->id]))),
            ]),
        );
    }
}
