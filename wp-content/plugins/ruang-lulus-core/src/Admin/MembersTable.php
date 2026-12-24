<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Account\AccountStatus;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Support\Time;
use WP_List_Table;
use WP_User;
use WP_User_Query;

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

final class MembersTable extends WP_List_Table
{
    private const int PER_PAGE = 30;

    public function __construct()
    {
        parent::__construct(['singular' => 'siswa', 'plural' => 'siswa', 'ajax' => false]);
    }

    #[\Override]
    public function get_columns(): array
    {
        return [
            'name' => 'Nama',
            'email' => 'Email',
            'status' => 'Status akun',
            'tier' => 'Membership',
            'targets' => 'Target ujian',
            'registered' => 'Mendaftar',
        ];
    }

    #[\Override]
    public function prepare_items(): void
    {
        $status = $this->currentStatus();
        $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));

        $query = new WP_User_Query([
            'role' => Roles::STUDENT,
            'number' => self::PER_PAGE,
            'paged' => $this->get_pagenum(),
            'orderby' => 'registered',
            'order' => 'DESC',
            'search' => $search !== '' ? "*{$search}*" : '',
            'search_columns' => ['user_email', 'display_name'],
            'meta_query' => $status ? [['key' => AccountStatus::META, 'value' => $status->value]] : [],
        ]);

        $this->items = $query->get_results();
        $this->_column_headers = [$this->get_columns(), [], [], 'name'];
        $this->set_pagination_args(['total_items' => $query->get_total(), 'per_page' => self::PER_PAGE]);
    }

    #[\Override]
    protected function get_views(): array
    {
        $current = $this->currentStatus();
        $links = ['semua' => [null, 'Semua']];

        foreach (AccountStatus::cases() as $status) {
            $links[$status->value] = [$status, $status->label()];
        }

        return array_map(static fn (array $link): string => sprintf(
            '<a href="%s"%s>%s</a>',
            esc_url(Menu::url('rl-anggota', $link[0] ? ['status' => $link[0]->value] : [])),
            $link[0] === $current ? ' class="current" aria-current="page"' : '',
            esc_html($link[1]),
        ), $links);
    }

    #[\Override]
    public function no_items(): void
    {
        echo 'Belum ada siswa pada daftar ini.';
    }

    /** @param WP_User $item */
    #[\Override]
    protected function column_default($item, $column_name): string
    {
        return esc_html(match ($column_name) {
            'email' => $item->user_email,
            'targets' => implode(', ', array_map(
                static fn (Category $target): string => $target->name,
                Profile::targets($item->ID),
            )) ?: 'Belum memilih',
            'registered' => Time::show($item->user_registered, 'j M Y'),
            default => '',
        });
    }

    protected function column_name(WP_User $user): string
    {
        return '<strong>' . esc_html($user->display_name) . '</strong>';
    }

    protected function column_tier(WP_User $user): string
    {
        $html = esc_html(MembershipAccess::displayTier($user->ID)->label());

        return Capability::ManageSettings->allowed()
            ? sprintf('%s<br><a href="%s">Atur akses</a>', $html, esc_url(Menu::url('rl-anggota', ['akses' => $user->ID])))
            : $html;
    }

    protected function column_status(WP_User $user): string
    {
        $status = AccountStatus::of($user->ID);
        $html = esc_html($status->label());

        if ($status !== AccountStatus::Active && Capability::SupportMembers->allowed()) {
            $url = wp_nonce_url(
                admin_url("admin-post.php?action=rl_resend&user={$user->ID}"),
                "rl_resend_{$user->ID}",
            );
            $html .= sprintf('<br><a href="%s">Kirim ulang email</a>', esc_url($url));
        }

        return $html;
    }

    private function currentStatus(): ?AccountStatus
    {
        return AccountStatus::tryFrom(sanitize_key(wp_unslash($_GET['status'] ?? '')));
    }
}
