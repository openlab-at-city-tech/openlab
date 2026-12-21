<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */

$customizeArea = B2S_System::customizeArea();
$isVideo = (isset($_GET['isVideo']) && (int) $_GET['isVideo'] == 1) ? true : false;
$assAccount = B2S_Tools::getAssistiniAccountData();
?>
<svg width="0" height="0" style="display:none">
    <defs>
        <symbol id="i-robot" viewBox="0 0 24 24">
            <rect x="5" y="7" width="14" height="13" rx="3"></rect>
            <path d="M12 3v4M8.5 13h.01M15.5 13h.01M9 17h6"></path>
            <path d="M5 11H3.5M20.5 11H19"></path>
        </symbol>
    </defs>
</svg>
<!-- Sidebar|Start -Include-->
<div class="col-md-3 del-padding-left hidden-xs hidden-sm">
    <div class="panel panel-default">
        <div class="panel-body">
            <div class="col-md-12 del-padding-right">
                <div class="row">
                    <div class="media">
                        <?php if (is_array($customizeArea) && isset($customizeArea['image_path']) && !empty($customizeArea['image_path'])) { ?>
                            <div class="col-md-12 del-padding-left">
                                <img class="img-responsive" src="<?php echo esc_url($customizeArea['image_path']); ?>" alt="logo">    
                            </div> 
                        <?php } else { ?>
                            <div class="col-md-2 del-padding-left">
                                <a class="" href="admin.php?page=blog2social">
                                    <img class="img-responsive b2s-img-logo" src="<?php echo esc_url(plugins_url('/assets/images/b2s_64.png', B2S_PLUGIN_FILE)); ?>" alt="logo">
                                </a>
                            </div> 
                            <div class="col-md-10 del-padding-left">
                                <div class="media-body">
                                    <?php if (!B2S_System::isblockedArea('B2S_MENU_ITEM_LOGO', B2S_PLUGIN_ADMIN)) { ?>
                                        <a href="admin.php?page=blog2social" class="b2s-btn-logo"><?php esc_html_e("Blog2Social", "blog2social") ?></a> 
                                        <div class="b2s-sidebar-version padding-left-5"><?php echo ($b2sLastVersion !== false) ? esc_html__("Version", "blog2social") . ' ' . esc_html(B2S_Util::getVersion($b2sLastVersion)) : ''; ?> </div>
                                    <?php } ?>
                                </div>                               
                            </div>
                        <?php } ?>
                    </div>
                </div>

                <?php if (!B2S_System::isblockedArea('B2S_MENU_ITEM_LICENSE', B2S_PLUGIN_ADMIN)) { ?> 
                    <div class="row">
                        <div class="panel panel-default b2s-margin-right-10 b2s-margin-bottom-10 b2s-margin-top-8 license-card">
                            <div class="panel-body b2s-padding-10">
                                <div class="media d-flex">
                                    <div class="align-self-center">
                                        <i class="glyphicon glyphicon-stats glyphicon-success float-left"></i>
                                        <span class="b2s-sidebar-licence"><?php esc_html_e("License", "blog2social") ?>:</span>
                                        <a href="admin.php?page=blog2social-premium" class="b2s-sidebar-btn-licence b2s-key-name">
                                            <?php
                                            $versionType = unserialize(B2S_PLUGIN_VERSION_TYPE);
                                            if (defined("B2S_PLUGIN_TRAIL_END") && strtotime(B2S_PLUGIN_TRAIL_END) > time()) {
                                                echo 'FREE-TRIAL (' . esc_html($versionType[B2S_PLUGIN_USER_VERSION]) . ')';
                                            } else {
                                                echo esc_html($versionType[B2S_PLUGIN_USER_VERSION]);
                                            }
                                            ?></a>
                                        <?php
                                        if (B2S_PLUGIN_USER_VERSION == 0) {
                                            if ((defined("B2S_PLUGIN_TRAIL_END") && strtotime(B2S_PLUGIN_TRAIL_END) < time()) || get_option('B2S_PLUGIN_DISABLE_TRAIL') == true) {
                                                echo '<a class="btn-link b2s-free-link padding-left-5" target="_blank" href="' . esc_url(B2S_Tools::getSupportLink('upgrade_version')) . '">' . esc_html__('Upgrade to Premium', 'blog2social') . '</a>';
                                            } else {
                                                echo '<br><a class="btn-link b2s-free-link padding-left-16" target="_blank" href="' . esc_url(B2S_Tools::getSupportLink('trial')) . '">' . esc_html__('Start your 30-day free Premium trial', 'blog2social') . '</a>';
                                            }
                                        }
                                        ?>                                        
                                        <br>
                                        <?php if (defined('B2S_PLUGIN_ADDON_VIDEO') && !empty(B2S_PLUGIN_ADDON_VIDEO)) { ?>
                                            <div class="b2s-sidebar-video-addon padding-left-16">
                                                <?php esc_html_e("Addon", "blog2social") ?>: <a href="admin.php?page=blog2social-video" class="b2s-sidebar-btn-video-addon"><?php esc_html_e("Video", "blog2social") ?></a>
                                            </div>
                                        <?php } ?>
                                    </div>
                                    <?php
                                    $cond = get_option('B2S_PLUGIN_USER_VERSION_' . B2S_PLUGIN_BLOG_USER_ID);

                                    if (!$isVideo) {
                                        //COND: All Network-Integration by licence
                                        if ($cond !== false && is_array($cond) && !empty($cond) && isset($cond['B2S_PLUGIN_LICENCE_CONDITION'])) {
                                            $licenceCond = $cond['B2S_PLUGIN_LICENCE_CONDITION'];
                                            if (isset($licenceCond['open_daily_post_quota']) && isset($licenceCond['open_sched_post_quota'])) {
                                                ?>
                                                <hr class="b2s-margin-bottom-10">
                                                <?php
                                                if (B2S_PLUGIN_USER_VERSION > 0) {
                                                    if (defined("B2S_PLUGIN_TRAIL_END") && strtotime(B2S_PLUGIN_TRAIL_END) > time()) {
                                                        ?>
                                                        <h3 class="b2s-h3 b2s-stats-h3"><?php esc_html_e("Your post volume", "blog2social") ?></h3>                                                                                                    
                                                    <?php } else { ?>
                                                        <h3 class="b2s-h3 b2s-stats-h3"><?php esc_html_e("Your yearly post volume", "blog2social") ?></h3>                                                    
                                                    <?php } ?>
                                                <?php } else { ?>
                                                    <h3 class="b2s-h3 b2s-stats-h3"><?php esc_html_e("Your daily post volume", "blog2social") ?></h3>                                     
                                                    <?php
                                                }
                                                $openCond = $licenceCond['open_daily_post_quota'];
                                                $totalCond = $licenceCond['total_daily_post_quota'];
                                                if (B2S_PLUGIN_USER_VERSION > 0) {
                                                    $openCond = $licenceCond['open_sched_post_quota'];
                                                    $totalCond = $licenceCond['total_sched_post_quota'];
                                                }

                                                echo wp_kses(B2S_Notice::getPostStats($openCond, $totalCond), array(
                                                    'div' => array(
                                                        'class' => array(),
                                                        'style' => array()
                                                    ),
                                                    'a' => array(
                                                        'target' => array(),
                                                        'href' => array(),
                                                        'class' => array()
                                                    ),
                                                    'span' => array(
                                                        'class' => array()
                                                    )
                                                ));
                                                ?>
                                                <div class="media-body b2s-font-size-11">
                                                    <span class="b2s-span-float-left"><span id="current_licence_open_sched_post_quota" class="b2s-text-bold"><?php echo (int) $openCond ?></span> <?php esc_html_e("remaining from", "blog2social") ?> <?php echo (int) $totalCond; ?></span>
                                                    <?php $linkRouting = ((defined("B2S_PLUGIN_TRAIL_END") && strtotime(B2S_PLUGIN_TRAIL_END) > time()) || (B2S_PLUGIN_USER_VERSION == 0)) ? 'upgrade_version' : 'addon_post_volume'; ?>
                                                    <span class="b2s-span-float-right"><a target="_blank" href="<?php echo esc_url(B2S_Tools::getSupportLink($linkRouting)); ?>"><?php esc_html_e("Need more?", "blog2social") ?></a></span>
                                                    <div class="clearfix"></div>
                                                </div>
                                                <?php
                                            }

                                            if (isset($licenceCond['open_daily_post_quota'])) {
                                                ?>                                       
                                                <input type="hidden" id="current_licence_open_daily_post_quota" name="current_licence_open_daily_post_quota" value="<?php echo esc_attr($licenceCond['open_daily_post_quota']); ?>" />
                                                <?php
                                                $dailyLimit = ((int) $licenceCond['open_daily_post_quota'] <= 0) ? '' : 'b2s-info-display-none';
                                                ?>
                                                <h3 class="b2s-h3 b2s-current-licence-open-daily-post-quota-sidebar-info b2s-color-red b2s-margin-0 b2s-text-underline <?php echo esc_html($dailyLimit); ?> b2s-text-bold"><?php echo esc_html(sprintf(
                                                    // translators: %s daly limit of posts
                                                    __('Daily Limit of %d posts reached!', 'blog2social'), esc_html($licenceCond['total_daily_post_quota']))); ?></h3>
                                                <?php
                                            }
                                        }
                                    }

                                    //Cond: Network ADD X-Integration
                                    if ($cond !== false && is_array($cond) && !empty($cond) && isset($cond['B2S_PLUGIN_NETWORK_CONDITION'][45]) && !empty($cond['B2S_PLUGIN_NETWORK_CONDITION'][45])) {
                                        $networkCond = $cond['B2S_PLUGIN_NETWORK_CONDITION'][45];
                                        $openNetCond = $networkCond->open_sched_post_quota;
                                        $totalNetCond = $networkCond->total_sched_post_quota;
                                        ?>
                                        <br><h3 class="b2s-h3 b2s-stats-h3"><?php esc_html_e("Your monthly X post volume", "blog2social") ?></h3>                                     

                                        <?php
                                        echo wp_kses(B2S_Notice::getPostStats($openNetCond, $totalNetCond), array(
                                            'div' => array(
                                                'class' => array(),
                                                'style' => array()
                                            ),
                                            'a' => array(
                                                'target' => array(),
                                                'href' => array(),
                                                'class' => array()
                                            ),
                                            'span' => array(
                                                'class' => array()
                                            )
                                        ));
                                        ?>

                                        <div class="media-body b2s-font-size-11">
                                            <span class="b2s-span-float-left"><span id="current_network_open_sched_post_quota" class="b2s-text-bold"><?php echo (int) $openNetCond ?></span> <?php esc_html_e("remaining from", "blog2social") ?> <?php echo (int) $totalNetCond; ?></span>
                                            <span class="b2s-span-float-right"><a target="_blank" href="<?php echo esc_url(B2S_Tools::getSupportLink('addon_network_integration')); ?>"><?php esc_html_e("Need more?", "blog2social") ?></a></span>
                                            <div class="clearfix"></div>
                                        </div>

                                        <?php
                                        if (isset($networkCond->open_daily_post_quota)) {
                                            ?>
                                            <input type="hidden" id="current_network_open_daily_post_quota" name="current_network_open_daily_post_quota" value="<?php echo esc_attr($networkCond->open_daily_post_quota); ?>" />
                                            <?php
                                            $dailyLimit = ((int) $networkCond->open_daily_post_quota <= 0) ? '' : 'b2s-info-display-none';
                                            ?>
                                            <h3 class="b2s-h3 b2s-current-network-open-daily-post-quota-sidebar-info b2s-color-red b2s-margin-0 b2s-text-underline <?php echo esc_html($dailyLimit); ?> b2s-text-bold"><?php echo esc_html(sprintf(
                                                // translators: %s daly limit of posts
                                                __('Daily Limit of %d X posts reached!', 'blog2social'), esc_html($networkCond->total_daily_post_quota))); ?></h3>
                                            <?php
                                        }
                                    }
                                    ?>
                                    <div class="clearfix"></div>
                                </div>
                            </div>
                        </div>

                        <div class="b2s-ass-sidebar-account panel panel-default b2s-margin-right-10 b2s-margin-bottom-10 license-card"<?php echo $assAccount['connected'] ? '' : ' style="display:none;"'; ?>>
                            <div class="panel-body b2s-padding-10">
                                <div class="media d-flex align">
                                    <div class="align-self-center">
                                        <div class="b2s-sidebar-ass-header">
                                            <img src="<?php echo esc_url(plugins_url('/assets/images/ass/assistini-logo-face-small.png', B2S_PLUGIN_FILE)); ?>" alt="Assistini">
                                            <span class="b2s-sidebar-ass-title"><?php esc_html_e("AI Assistant", "blog2social") ?></span>
                                            <div class="b2s-sidebar-ass-actions">
                                                <button type="button" class="b2s-sidebar-ass-quota-reload" title="<?php esc_attr_e('Refresh AI quota', 'blog2social'); ?>" aria-label="<?php esc_attr_e('Refresh AI quota', 'blog2social'); ?>">
                                                    <i class="glyphicon glyphicon-refresh" aria-hidden="true"></i>
                                                </button>
                                                <a id="b2s-sidebar-ship-ass-account" class="b2s-sidebar-ass-icon-btn" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(B2S_Tools::getSupportLink('ass_account')); ?>" title="<?php esc_attr_e("Manage Account", "blog2social"); ?>" aria-label="<?php esc_attr_e("Manage Account", "blog2social"); ?>">
                                                    <i class="glyphicon glyphicon-cog" aria-hidden="true"></i>
                                                </a>
                                                <button type="button" id="b2s-sidebar-ship-ass-logout-btn" class="b2s-sidebar-ass-icon-btn" title="<?php esc_attr_e('Disconnect AI Assistant', 'blog2social'); ?>" aria-label="<?php esc_attr_e('Disconnect AI Assistant', 'blog2social'); ?>">
                                                    <i class="glyphicon glyphicon-log-out" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <hr class="b2s-margin-bottom-10">
                                        <div class="media-body b2s-font-size-11">
                                            <span id="b2s-sidebar-ship-ass-words" class="b2s-span-float-left"><span id="sidebar_ship_ass_words_open" class="b2s-text-bold"><?php echo esc_html($assAccount['words_open']); ?></span> <?php esc_html_e("remaining from", "blog2social") ?> <span id="sidebar_ship_ass_words_total" class="b2s-text-bold"><?php echo esc_html($assAccount['words_total']); ?></span> <?php esc_html_e("credits", "blog2social"); ?></span>
                                            <span class="b2s-sidebar-ass-buy-credits b2s-span-float-right"<?php echo (int) $assAccount['words_open'] < 1 ? '' : ' style="display:none;"'; ?>><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(B2S_Tools::getSupportLink('ass_account_buy')); ?>"><?php esc_html_e("Buy more credits", "blog2social"); ?></a></span>
                                            <div class="clearfix"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="b2s-ass-disconnect-modal" tabindex="-1" role="dialog" aria-labelledby="b2s-ass-disconnect-modal-title" aria-hidden="true">
                            <div class="modal-dialog" role="document">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <button type="button" class="close" data-dismiss="modal" aria-label="<?php esc_attr_e('Cancel', 'blog2social'); ?>"><span aria-hidden="true">&times;</span></button>
                                        <h4 class="modal-title" id="b2s-ass-disconnect-modal-title"><?php esc_html_e('Disconnect AI Assistant', 'blog2social'); ?></h4>
                                    </div>
                                    <div class="modal-body">
                                        <p><?php esc_html_e('Are you sure you want to disconnect the AI Assistant?', 'blog2social'); ?></p>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-default" data-dismiss="modal"><?php esc_html_e('Cancel', 'blog2social'); ?></button>
                                        <button type="button" id="b2s-sidebar-ass-disconnect-confirm-btn" class="btn btn-primary"><?php echo esc_html_x('Disconnect', 'AI Assistant disconnect confirmation button', 'blog2social'); ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
<?php } ?>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>
</div>