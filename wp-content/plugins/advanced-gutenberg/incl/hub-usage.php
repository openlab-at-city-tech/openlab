<?php

/**
 * Registers local PublishPress Hub Usage counts for PublishPress Blocks.
 */

defined('ABSPATH') || exit;

class Advgb_Hub_Usage
{
    /**
     * Adds the plugin's Usage section when Hub requests it.
     */
    public static function register(array $sections): array
    {
        $sections[] = [
            'id' => 'blocks',
            'label' => __('PublishPress Blocks', 'advanced-gutenberg'),
            'edition' => 'free',
            'items' => [
                self::item('disabled_blocks', 'format_disabled_blocks'),
                self::item('block_defaults', 'format_block_defaults'),
                self::item('role_profiles', 'format_role_profiles'),
                self::item('custom_styles', 'format_custom_styles'),
                self::item('control_presets', 'format_control_presets'),
                self::item('insertion_rules', 'format_insertion_rules'),
                self::item('open_notes', 'format_open_notes'),
                self::item('newsletter_submissions', 'format_newsletter_submissions'),
            ],
            'count' => [self::class, 'count'],
        ];

        return $sections;
    }

    private static function item(string $id, string $formatter): array
    {
        $callback = [self::class, $formatter];

        return [
            'id' => $id,
            'screen' => $callback,
            'email' => $callback,
        ];
    }

    public static function count(): array
    {
        $disabledBlocks = (array) get_option('advgb_blocks_enabled', []);
        $insertionRules = wp_count_posts('advgb_insert_block');

        return [
            'disabled_blocks' => count(array_filter($disabledBlocks, static function ($enabled) { return !$enabled; })),
            'block_defaults' => self::countOption('advgb_blocks_default_config'),
            'role_profiles' => self::countOption('advgb_blocks_user_roles'),
            'custom_styles' => self::countOption('advgb_custom_styles'),
            'control_presets' => self::countOption('advgb_block_control_presets'),
            'insertion_rules' => (int) ($insertionRules->publish ?? 0),
            'open_notes' => (int) get_comments(['type' => 'note', 'status' => 'hold', 'parent' => 0, 'count' => true]),
            'newsletter_submissions' => self::countOption('advgb_newsletter_saved'),
        ];
    }

    private static function countOption(string $option): int
    {
        $items = get_option($option, []);

        return is_array($items) ? count($items) : 0;
    }

    public static function format_disabled_blocks(int $count): string
    {
        // translators: %d: Number of disabled blocks.
        return sprintf(_n('%d globally disabled block', '%d globally disabled blocks', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_block_defaults(int $count): string
    {
        // translators: %d: Number of block defaults.
        return sprintf(_n('%d block with customized defaults', '%d blocks with customized defaults', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_role_profiles(int $count): string
    {
        // translators: %d: Number of role profiles.
        return sprintf(_n('%d role with block access settings', '%d roles with block access settings', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_custom_styles(int $count): string
    {
        // translators: %d: Number of custom styles.
        return sprintf(_n('%d saved block style', '%d saved block styles', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_control_presets(int $count): string
    {
        // translators: %d: Number of control presets.
        return sprintf(_n('%d block control preset', '%d block control presets', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_insertion_rules(int $count): string
    {
        // translators: %d: Number of insertion rules.
        return sprintf(_n('%d published block insertion rule', '%d published block insertion rules', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_open_notes(int $count): string
    {
        // translators: %d: Number of open notes.
        return sprintf(_n('%d open editor note', '%d open editor notes', $count, 'advanced-gutenberg'), $count);
    }

    public static function format_newsletter_submissions(int $count): string
    {
        // translators: %d: Number of newsletter submissions.
        return sprintf(_n('%d saved newsletter signup', '%d saved newsletter signups', $count, 'advanced-gutenberg'), $count);
    }
}

add_filter('publishpress_hub_usage_stats', [Advgb_Hub_Usage::class, 'register']);
