<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */

wp_nonce_field('b2s_security_nonce', 'b2s_security_nonce');
$assConnected = false;
global $wpdb;
if ($wpdb->get_var($wpdb->prepare("SELECT `id`, `access_token` FROM `{$wpdb->prefix}b2s_user_tool` WHERE `blog_user_id` = %d AND `tool_id` = 1", (int) B2S_PLUGIN_BLOG_USER_ID))) {
    $sqlResult = $wpdb->get_row($wpdb->prepare("SELECT `id`, `access_token` FROM `{$wpdb->prefix}b2s_user_tool` WHERE `blog_user_id` = %d AND `tool_id` = 1", (int) B2S_PLUGIN_BLOG_USER_ID));
    if (isset($sqlResult->id) && (int) $sqlResult->id > 0 && isset($sqlResult->access_token) && !empty($sqlResult->access_token)){
        $assConnected = true;
    }
}

// Existing license levels (see B2S_PLUGIN_VERSION_TYPE): 0 Free, 1 Smart, 2 Pro, 3 Business, 4 Premium.
$b2sAiImageAccess = (defined('B2S_PLUGIN_USER_VERSION') && (int) B2S_PLUGIN_USER_VERSION >= 2);
// Existing post creation workflow ("Share Posts": WordPress content or own custom post).
$b2sAiCreatePostUrl = admin_url('admin.php?page=blog2social-post');
// Tells the shared activation modal in header.php to use the neutral Blog2Social design.
$b2sAssAuthModalContext = 'ai-page';

$b2sAiDefaultLabel   = __('Activate AI Assistant', 'blog2social');
$b2sAiConnectedLabel = __('AI Assistant connected', 'blog2social');

// Shared inline icons (decorative, 24x24 line icons).
$b2sAiIconSparkles = '<path d="M12 3.5l1.9 5.1 5.1 1.9-5.1 1.9-1.9 5.1-1.9-5.1L5 10.5l5.1-1.9z"/><path d="M18.5 16.5l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/>';
$b2sAiIconImage    = '<rect x="3.5" y="5" width="17" height="14" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="M20.5 15.5l-4.5-4.5-8 8"/>';
$b2sAiIconAllowed  = array('path' => array('d' => true), 'rect' => array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true), 'circle' => array('cx' => true, 'cy' => true, 'r' => true));

// V3 (experimental): interactive previews with prepared local content. No API requests, independent of license and AI connection.
// V3.1: example images created with the Blog2Social AI image function, same prompt, different styles.
// The preview shows them in random order (see ai.dashboard.js). Only existing local files are used.
$b2sAiImageExamples = array();
foreach (array(
    'photorealism' => __('Photorealism', 'blog2social'),
    'line-art'     => __('Line Art', 'blog2social'),
    'toon'         => __('Toon / Cel Shading', 'blog2social'),
    'art-nouveau'  => __('Art Nouveau', 'blog2social'),
    'noir'         => __('Noir', 'blog2social'),
    'solarpunk'    => __('Solarpunk', 'blog2social'),
    'mythological' => __('Mythological / Historical', 'blog2social'),
    'generative'   => __('Generative / Algorithmic', 'blog2social'),
    'renaissance'  => __('Renaissance', 'blog2social'),
    'oil-painting' => __('Oil Painting', 'blog2social'),
) as $b2sAiStyleKey => $b2sAiStyleLabel) {
    if (file_exists(B2S_PLUGIN_DIR . 'assets/images/ai/examples/' . $b2sAiStyleKey . '.webp')) {
        $b2sAiImageExamples[] = array('src' => plugins_url('/assets/images/ai/examples/' . $b2sAiStyleKey . '.webp', B2S_PLUGIN_FILE), 'label' => $b2sAiStyleLabel);
    }
}
// Default motif (shown before the first generation).
$b2sAiExampleImageUrl = plugins_url('/assets/images/ai/ai-image-generation-example.webp', B2S_PLUGIN_FILE);
$b2sAiExampleImageAlt = __('Illustrative AI-generated example image: a linen shirt, a straw hat, sunglasses and lemons on a sunny terrace by the sea', 'blog2social');

// V3.2/V3.3: help & tutorial (AI templates). Same language logic as B2S_Tools::getSupportLink() ("de" -> German, otherwise English).
$b2sAiLang = (defined('B2S_LANGUAGE') && 'de' === substr(B2S_LANGUAGE, 0, 2)) ? 'de' : 'en';
$b2sAiFaqTemplatesUrl = B2S_Tools::getSupportLink('faq_ai_templates');
// Prepared position for a later FAQ about the AI image function: the link is shown only once a URL is set here.
$b2sAiFaqImagesUrl = '';
$b2sAiTutorialId = ('de' === $b2sAiLang) ? 'CR8cPPM5efs' : 'OK21G6xxiis';
$b2sAiTutorialYoutubeUrl = 'https://www.youtube.com/watch?v=' . $b2sAiTutorialId;
// Privacy-friendly embed domain; the player is only created after a click (see ai.dashboard.js).
$b2sAiTutorialEmbedUrl = 'https://www.youtube-nocookie.com/embed/' . $b2sAiTutorialId;
$b2sAiTutorialThumb = plugins_url('/assets/images/ai/tutorials/ai-templates-' . $b2sAiLang . '.webp', B2S_PLUGIN_FILE);
$b2sAiTutorialTitle = __('Personalize your posts with AI templates', 'blog2social');
// V3.3: AI templates demo – prepared text variants (tone x length) with matching hashtags.
// Only text is previewed; nothing is sent to an AI service or saved in the real AI templates.
$b2sAiTplTones = array(
    'friendly'     => __('Friendly', 'blog2social'),
    'professional' => __('Professional', 'blog2social'),
    'inspiring'    => __('Inspiring', 'blog2social'),
);
$b2sAiTplLengths = array(
    'short' => _x('Short', 'text length', 'blog2social'),
    'long'  => _x('Long', 'text length', 'blog2social'),
);
$b2sAiTplData = array(
    'texts' => array(
        'friendly' => array(
            'short' => __('Sunny days, fresh styles and new favorites.', 'blog2social'),
            'long'  => __('Sunny days, fresh styles and new favorites. Discover our summer collection inspired by Mediterranean sunshine. Light linen, warm colors and easy-going pieces that feel just as good on a city stroll as by the sea.', 'blog2social'),
        ),
        'professional' => array(
            'short' => __('Introducing our new summer collection.', 'blog2social'),
            'long'  => __('Introducing our new summer collection, combining timeless design with natural fabrics and Mediterranean influences. Each piece is designed for comfort and versatility, from relaxed linen shirts to elegant summer dresses for work and leisure.', 'blog2social'),
        ),
        'inspiring' => array(
            'short' => __('Let summer inspire your style.', 'blog2social'),
            'long'  => __('Let summer inspire your style. Embrace natural colors, flowing fabrics and the beauty of Mediterranean living. Slow down, step into the sun and create looks that feel as light and free as a summer evening by the sea.', 'blog2social'),
        ),
    ),
    'hashtags' => array(
        'friendly'     => __('#SummerVibes #NewCollection', 'blog2social'),
        'professional' => __('#SummerCollection #Fashion', 'blog2social'),
        'inspiring'    => __('#SummerInspiration #MediterraneanStyle', 'blog2social'),
    ),
);
// The longest variant reserves the height of the result (no layout shift); ai.dashboard.js refines this per screen width.
$b2sAiTplLongestTone = 'friendly';
foreach ($b2sAiTplData['texts'] as $b2sAiToneKey => $b2sAiToneTexts) {
    if (strlen($b2sAiToneTexts['long']) > strlen($b2sAiTplData['texts'][$b2sAiTplLongestTone]['long'])) {
        $b2sAiTplLongestTone = $b2sAiToneKey;
    }
}
// Existing license logic: custom AI templates from Smart (1); Free sees the upgrade instead of the setup link.
$b2sAiTplAccess = (defined('B2S_PLUGIN_USER_VERSION') && (int) B2S_PLUGIN_USER_VERSION >= 1);
$b2sAiNetworkPageUrl = admin_url('admin.php?page=blog2social-network');
$b2sAiIconSliders = '<path d="M4 6.5h9M17 6.5h3M4 12h3M11 12h9M4 17.5h11M19 17.5h1"/><circle cx="15" cy="6.5" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="17.5" r="2"/>';
$b2sAiIconBook = '<path d="M12 7.5V20"/><path d="M3.5 5.5h5A3.5 3.5 0 0 1 12 9v11a2.5 2.5 0 0 0-2.5-2.5h-6z"/><path d="M20.5 5.5h-5A3.5 3.5 0 0 0 12 9v11a2.5 2.5 0 0 1 2.5-2.5h6z"/>';
$b2sAiIconPlay = '<path d="M8 5.5v13l10.5-6.5z"/>';
// Further settings of the real AI templates (visual hint only, no input fields).
$b2sAiTplMore = array(
    array(__('Content goals', 'blog2social'), '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>'),
    array(__('Language', 'blog2social'), '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17"/><path d="M12 3.5c2.4 2.5 3.6 5.3 3.6 8.5s-1.2 6-3.6 8.5c-2.4-2.5-3.6-5.3-3.6-8.5s1.2-6 3.6-8.5z"/>'),
    array(__('Writing style', 'blog2social'), '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>'),
    array(__('Hashtags', 'blog2social'), '<path d="M10 4L8 20M16 4l-2 16M4.5 9h16M3.5 15h16"/>'),
    array(__('Emojis', 'blog2social'), '<circle cx="12" cy="12" r="8.5"/><path d="M8.5 14.5a4.5 4.5 0 0 0 7 0"/><path d="M9 9.5h.01M15 9.5h.01"/>'),
    array(__('Custom prompts', 'blog2social'), '<path d="M20.5 11.5a8 8 0 0 1-11.6 7.1L3.5 20l1.4-4.6A8 8 0 1 1 20.5 11.5z"/><path d="M8.5 10h7M8.5 13.5h4.5"/>'),
);

// Page-only script (loaded in the footer, only on this page).
// Depends on jQuery/Bootstrap (registered in Loader.php) only for the video modal; ensures the correct footer order.
wp_enqueue_script('B2SAIDASHBOARDJS', plugins_url('assets/js/b2s/ai.dashboard.js', B2S_PLUGIN_FILE), array('jquery', 'B2SBOOTSTRAPJS'), B2S_PLUGIN_VERSION, true);
?>

<input type="hidden" id="b2sServerUrl" value="<?php echo esc_url(B2S_PLUGIN_SERVER_URL); ?>">

<div class="b2s-container">
    <div class="b2s-inbox">
        <div class="col-md-12 del-padding-left">
            <?php require_once (B2S_PLUGIN_DIR . 'views/b2s/html/sidebar.php'); ?>

            <div class="col-md-9 del-padding-left del-padding-right">
                <?php require_once (B2S_PLUGIN_DIR . 'views/b2s/html/header.php'); ?>
                <div class="clearfix"></div>

                <div class="b2s-ai-page">

                    <!-- HERO -->
                    <section class="b2s-ai-hero" aria-labelledby="b2s-ai-hero-title">
                        <div class="b2s-ai-hero-copy">
                            <p class="b2s-ai-eyebrow"><?php esc_html_e('Your AI Assistant', 'blog2social'); ?></p>
                            <h1 id="b2s-ai-hero-title"><?php esc_html_e('Create smarter social media content with AI.', 'blog2social'); ?></h1>
                            <p class="b2s-ai-hero-desc">
                                <?php esc_html_e('Create engaging captions and stunning visuals for your social media channels. All within Blog2Social.', 'blog2social'); ?>
                            </p>
                            <div class="b2s-ai-hero-actions">
                                <button type="button"
                                        class="b2s-ass-register-btn b2s-ai-btn b2s-ai-btn-primary b2s-ai-btn-connect <?php echo esc_attr($assConnected ? 'btn-success-assistini-connected is-connected b2s-btn-disabled b2s-ass-connected' : ''); ?>"
                                        data-default-label="<?php echo esc_attr($b2sAiDefaultLabel); ?>"
                                        data-connected-label="<?php echo esc_attr($b2sAiConnectedLabel); ?>"
                                        <?php echo $assConnected ? 'aria-disabled="true"' : ''; ?>>
                                    <?php echo $assConnected ? esc_html($b2sAiConnectedLabel) : esc_html($b2sAiDefaultLabel); ?>
                                </button>
                                <a class="b2s-ai-btn b2s-ai-btn-primary b2s-ai-ass-connected-indicator <?php echo esc_attr($assConnected ? '' : 'b2s-ai-hidden'); ?>"
                                   href="<?php echo esc_url($b2sAiCreatePostUrl); ?>">
                                    <?php esc_html_e('Create a social media post', 'blog2social'); ?>
                                </a>
                                <button type="button"
                                        class="b2s-ass-logout-btn b2s-ai-btn-logout btn-link <?php echo esc_attr($assConnected ? '' : 'b2s-ai-hidden'); ?>">
                                    <?php esc_html_e('log out', 'blog2social'); ?>
                                </button>
                            </div>
                        </div>
                        <div class="b2s-ai-hero-visual" aria-hidden="true">
                            <div class="b2s-ai-hero-float">
                                <img src="<?php echo esc_url(plugins_url('/assets/images/ai/ai-assistant-hero.png', B2S_PLUGIN_FILE)); ?>" width="459" height="431" alt="">
                                <span class="b2s-ai-hero-glow b2s-ai-hero-glow-1"></span>
                                <span class="b2s-ai-hero-glow b2s-ai-hero-glow-2"></span>
                            </div>
                        </div>
                    </section>

                    <div class="b2s-ai-content">

                        <!-- AI TOOLS -->
                        <section class="b2s-ai-section" aria-labelledby="b2s-ai-tools-title">
                            <h2 id="b2s-ai-tools-title" class="b2s-ai-section-title"><?php esc_html_e('Your AI tools in Blog2Social', 'blog2social'); ?></h2>
                            <div class="b2s-ai-tools">

                                <!-- AI Text Assistant -->
                                <article class="b2s-ai-tool-card" aria-labelledby="b2s-ai-tool-text-title">
                                    <div class="b2s-ai-tool-head">
                                        <span class="b2s-ai-tool-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M4 6h11M4 11h8M4 16h6"/><path d="M17.5 11.5l.9 2.6 2.6.9-2.6.9-.9 2.6-.9-2.6-2.6-.9 2.6-.9z"/></svg>
                                        </span>
                                        <div class="b2s-ai-tool-heading">
                                            <h3 id="b2s-ai-tool-text-title"><?php esc_html_e('AI Text Assistant', 'blog2social'); ?></h3>
                                            <p class="b2s-ai-tool-license"><?php esc_html_e('Available in all versions', 'blog2social'); ?></p>
                                        </div>
                                    </div>
                                    <p class="b2s-ai-tool-desc"><?php esc_html_e('Create and optimize engaging social media captions tailored to your social networks.', 'blog2social'); ?></p>

                                    <?php /* Interactive preview with prepared example content (no AI request). Without JS it shows the final result statically. */ ?>
                                    <div class="b2s-ai-demo b2s-ai-demo-text" role="group" aria-label="<?php esc_attr_e('Interactive preview', 'blog2social'); ?>" data-b2s-ai-text-demo data-state="done">
                                        <span class="b2s-ai-demo-tag" aria-hidden="true"><?php esc_html_e('Interactive preview', 'blog2social'); ?></span>
                                        <div class="b2s-ai-demo-block">
                                            <span class="b2s-ai-demo-label"><?php esc_html_e('Your original text', 'blog2social'); ?></span>
                                            <p class="b2s-ai-demo-original"><?php esc_html_e('Discover our new summer collection.', 'blog2social'); ?></p>
                                        </div>
                                        <div class="b2s-ai-demo-step">
                                            <span class="b2s-ai-demo-step-line" aria-hidden="true"></span>
                                            <button type="button" class="b2s-ai-demo-run" data-b2s-ai-run
                                                    data-label-again="<?php esc_attr_e('Optimize again', 'blog2social'); ?>">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                <span class="b2s-ai-demo-run-label"><?php esc_html_e('Optimize with AI', 'blog2social'); ?></span>
                                            </button>
                                            <span class="b2s-ai-demo-step-chip b2s-ai-nojs-only">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                <?php esc_html_e('Optimize with AI', 'blog2social'); ?>
                                            </span>
                                            <span class="b2s-ai-demo-step-line" aria-hidden="true"></span>
                                        </div>
                                        <div class="b2s-ai-demo-result">
                                            <span class="b2s-ai-demo-label b2s-ai-demo-label-accent">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                <?php esc_html_e('AI-optimized caption', 'blog2social'); ?>
                                            </span>
                                            <div class="b2s-ai-demo-type">
                                                <?php /* the "full" paragraph reserves the final height, so the typewriter causes no layout shift */ ?>
                                                <p class="b2s-ai-demo-type-full" data-b2s-ai-full><?php esc_html_e('Fresh styles for sunny days. Discover effortless summer looks and find your new favorites.', 'blog2social'); ?></p>
                                                <p class="b2s-ai-demo-type-live" aria-hidden="true"><span data-b2s-ai-live></span><span class="b2s-ai-demo-cursor"></span></p>
                                                <span class="b2s-ai-demo-placeholder" aria-hidden="true">
                                                    <span class="b2s-ai-demo-skeleton"></span><span class="b2s-ai-demo-skeleton"></span><span class="b2s-ai-demo-skeleton is-short"></span>
                                                    <span class="b2s-ai-demo-hint"><?php esc_html_e('Your optimized caption will appear here.', 'blog2social'); ?></span>
                                                </span>
                                                <span class="b2s-ai-demo-status" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                    <?php esc_html_e('Optimizing your caption…', 'blog2social'); ?>
                                                </span>
                                            </div>
                                            <p class="b2s-ai-demo-hashtags"><?php esc_html_e('#SummerStyle #NewCollection', 'blog2social'); ?></p>
                                        </div>
                                        <span class="screen-reader-text" aria-live="polite" data-b2s-ai-announce data-message="<?php esc_attr_e('Your optimized caption is ready.', 'blog2social'); ?>"></span>
                                    </div>

                                    <ul class="b2s-ai-benefits">
                                        <li><?php esc_html_e('Tailor your captions to each social network', 'blog2social'); ?></li>
                                        <li><?php esc_html_e('Create and optimize captions in seconds', 'blog2social'); ?></li>
                                    </ul>

                                    <div class="b2s-ai-tool-cta">
                                        <a class="b2s-ai-btn b2s-ai-btn-primary" href="<?php echo esc_url($b2sAiCreatePostUrl); ?>">
                                            <?php esc_html_e('Try AI Text Assistant', 'blog2social'); ?>
                                        </a>
                                    </div>
                                </article>

                                <!-- AI Image Generator -->
                                <article class="b2s-ai-tool-card" aria-labelledby="b2s-ai-tool-image-title">
                                    <div class="b2s-ai-tool-head">
                                        <span class="b2s-ai-tool-icon" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconImage, $b2sAiIconAllowed); ?></svg>
                                        </span>
                                        <div class="b2s-ai-tool-heading">
                                            <h3 id="b2s-ai-tool-image-title">
                                                <?php esc_html_e('AI Image Generator', 'blog2social'); ?>
                                                <span class="b2s-ai-badge-new"><?php esc_html_e('New', 'blog2social'); ?></span>
                                            </h3>
                                            <p class="b2s-ai-tool-license"><?php esc_html_e('Available from Pro', 'blog2social'); ?></p>
                                        </div>
                                    </div>
                                    <p class="b2s-ai-tool-desc"><?php esc_html_e('Create matching images for your social media posts directly in Blog2Social.', 'blog2social'); ?></p>

                                    <?php /* Interactive preview with prepared local images (no API request, no credits). Available for all license levels. */ ?>
                                    <div class="b2s-ai-demo b2s-ai-demo-image" role="group" aria-label="<?php esc_attr_e('Interactive preview', 'blog2social'); ?>" data-b2s-ai-image-demo data-state="done"
                                         data-examples="<?php echo esc_attr(wp_json_encode($b2sAiImageExamples)); ?>"
                                         data-alt-template="<?php
                                            // translators: %s is the name of an image style, e.g. "Noir"
                                            esc_attr_e('AI-generated example image in the style %s: summer fashion in Mediterranean sunshine', 'blog2social'); ?>">
                                        <span class="b2s-ai-demo-tag" aria-hidden="true"><?php esc_html_e('Interactive preview', 'blog2social'); ?></span>
                                        <div class="b2s-ai-demo-prompt">
                                            <span class="b2s-ai-demo-prompt-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                            </span>
                                            <div class="b2s-ai-demo-prompt-text">
                                                <span class="b2s-ai-demo-label"><?php esc_html_e('Your image prompt', 'blog2social'); ?><span class="b2s-ai-demo-style" data-b2s-ai-style></span></span>
                                                <p><?php esc_html_e('Summer fashion, Mediterranean sunshine, natural colors.', 'blog2social'); ?></p>
                                            </div>
                                            <button type="button" class="b2s-ai-demo-run" data-b2s-ai-run
                                                    data-label-again="<?php esc_attr_e('Generate again', 'blog2social'); ?>">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                <span class="b2s-ai-demo-run-label"><?php esc_html_e('Generate image preview', 'blog2social'); ?></span>
                                            </button>
                                        </div>
                                        <div class="b2s-ai-demo-canvas">
                                            <img class="b2s-ai-demo-img"
                                                 src="<?php echo esc_url($b2sAiExampleImageUrl); ?>"
                                                 width="1200" height="675" loading="lazy" decoding="async"
                                                 alt="<?php echo esc_attr($b2sAiExampleImageAlt); ?>">
                                            <span class="b2s-ai-demo-canvas-placeholder" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconImage, $b2sAiIconAllowed); ?></svg>
                                                <span><?php esc_html_e('Your image preview will appear here.', 'blog2social'); ?></span>
                                            </span>
                                            <span class="b2s-ai-demo-shimmer" aria-hidden="true"></span>
                                            <span class="b2s-ai-demo-status" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                <?php esc_html_e('Generating image…', 'blog2social'); ?>
                                            </span>
                                            <span class="b2s-ai-demo-progress" aria-hidden="true"><span></span></span>
                                        </div>
                                        <span class="screen-reader-text" aria-live="polite" data-b2s-ai-announce data-message="<?php esc_attr_e('Your image preview is ready.', 'blog2social'); ?>"></span>
                                    </div>

                                    <ul class="b2s-ai-benefits">
                                        <li><?php esc_html_e('Turn your content into engaging visuals', 'blog2social'); ?></li>
                                        <li><?php esc_html_e('Generate custom images for your social media posts', 'blog2social'); ?></li>
                                    </ul>

                                    <div class="b2s-ai-tool-cta">
                                        <?php if ($b2sAiImageAccess) { ?>
                                            <a class="b2s-ai-btn b2s-ai-btn-primary" href="<?php echo esc_url($b2sAiCreatePostUrl); ?>">
                                                <?php esc_html_e('Try AI Image Generator', 'blog2social'); ?>
                                            </a>
                                        <?php } else { ?>
                                            <a class="b2s-ai-btn b2s-ai-btn-outline" href="<?php echo esc_url(B2S_Tools::getSupportLink('upgrade_version')); ?>" target="_blank" rel="noopener noreferrer">
                                                <?php esc_html_e('Upgrade to Pro', 'blog2social'); ?>
                                                <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'blog2social'); ?></span>
                                            </a>
                                        <?php } ?>
                                        <?php /* prepared: FAQ link for the image function, shown only when $b2sAiFaqImagesUrl is set */ ?>
                                        <?php if (!empty($b2sAiFaqImagesUrl)) { ?>
                                            <a class="b2s-ai-help-link" href="<?php echo esc_url($b2sAiFaqImagesUrl); ?>" target="_blank" rel="noopener noreferrer">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconBook, $b2sAiIconAllowed); ?></svg>
                                                <?php esc_html_e('Learn how to create AI images', 'blog2social'); ?>
                                                <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'blog2social'); ?></span>
                                            </a>
                                        <?php } ?>
                                    </div>
                                </article>

                            </div>

                            <!-- AI Templates (text): same head as the tool cards, compact interactive preview, CTA + help -->
                            <article class="b2s-ai-templates" aria-labelledby="b2s-ai-tool-templates-title" data-b2s-ai-tutorial
                                     data-embed="<?php echo esc_url($b2sAiTutorialEmbedUrl); ?>"
                                     data-lang="<?php echo esc_attr($b2sAiLang); ?>"
                                     data-title="<?php echo esc_attr($b2sAiTutorialTitle); ?>">
                                <div class="b2s-ai-tool-head">
                                    <span class="b2s-ai-tool-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconSliders, $b2sAiIconAllowed); ?></svg>
                                    </span>
                                    <div class="b2s-ai-tool-heading">
                                        <h3 id="b2s-ai-tool-templates-title"><?php esc_html_e('AI Templates', 'blog2social'); ?></h3>
                                        <p class="b2s-ai-tool-license"><?php esc_html_e('Custom AI templates from Smart', 'blog2social'); ?></p>
                                    </div>
                                </div>
                                <p class="b2s-ai-tool-desc"><?php esc_html_e('Create posts that match your brand\'s voice with individual AI templates.', 'blog2social'); ?></p>

                                <?php /* Interactive preview: prepared texts only, no AI request, no credits, nothing is saved. Without JS the default result is shown statically. */ ?>
                                <div class="b2s-ai-demo b2s-ai-demo-template" role="group" aria-label="<?php esc_attr_e('Interactive preview', 'blog2social'); ?>" data-b2s-ai-template-demo data-state="done"
                                     data-texts="<?php echo esc_attr(wp_json_encode($b2sAiTplData)); ?>">
                                    <span class="b2s-ai-demo-tag" aria-hidden="true"><?php esc_html_e('Interactive preview', 'blog2social'); ?></span>
                                    <div class="b2s-ai-tpl-grid">
                                        <div class="b2s-ai-tpl-controls">
                                            <fieldset class="b2s-ai-tpl-field">
                                                <legend><?php esc_html_e('Tone of voice', 'blog2social'); ?></legend>
                                                <div class="b2s-ai-tpl-segments">
                                                    <?php foreach ($b2sAiTplTones as $b2sAiKey => $b2sAiLabel) { ?>
                                                        <label class="b2s-ai-tpl-segment"><input type="radio" name="b2s-ai-tpl-tone" value="<?php echo esc_attr($b2sAiKey); ?>" <?php checked('friendly', $b2sAiKey); ?>><span><?php echo esc_html($b2sAiLabel); ?></span></label>
                                                    <?php } ?>
                                                </div>
                                            </fieldset>
                                            <fieldset class="b2s-ai-tpl-field">
                                                <legend><?php esc_html_e('Text length', 'blog2social'); ?></legend>
                                                <div class="b2s-ai-tpl-segments">
                                                    <?php foreach ($b2sAiTplLengths as $b2sAiKey => $b2sAiLabel) { ?>
                                                        <label class="b2s-ai-tpl-segment"><input type="radio" name="b2s-ai-tpl-length" value="<?php echo esc_attr($b2sAiKey); ?>" <?php checked('short', $b2sAiKey); ?>><span><?php echo esc_html($b2sAiLabel); ?></span></label>
                                                    <?php } ?>
                                                </div>
                                            </fieldset>
                                            <button type="button" class="b2s-ai-demo-run" data-b2s-ai-run data-label-again="<?php esc_attr_e('Generate again', 'blog2social'); ?>">
                                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                <span class="b2s-ai-demo-run-label"><?php esc_html_e('Generate preview', 'blog2social'); ?></span>
                                            </button>
                                        </div>

                                        <div class="b2s-ai-demo-result b2s-ai-tpl-result">
                                            <div class="b2s-ai-demo-type">
                                                <?php /* invisible sizer with the longest variant: keeps the height constant for all settings */ ?>
                                                <p class="b2s-ai-tpl-sizer" aria-hidden="true"><?php echo esc_html($b2sAiTplData['texts'][$b2sAiTplLongestTone]['long']); ?><span class="b2s-ai-tpl-hashtags"><br><?php echo esc_html($b2sAiTplData['hashtags'][$b2sAiTplLongestTone]); ?></span></p>
                                                <p class="b2s-ai-demo-type-full" data-b2s-ai-full><?php echo esc_html($b2sAiTplData['texts']['friendly']['short']); ?><span class="b2s-ai-tpl-hashtags"><br><?php echo esc_html($b2sAiTplData['hashtags']['friendly']); ?></span></p>
                                                <p class="b2s-ai-demo-type-live" aria-hidden="true"><span data-b2s-ai-live></span><span class="b2s-ai-demo-cursor"></span></p>
                                                <span class="b2s-ai-demo-placeholder" aria-hidden="true">
                                                    <span class="b2s-ai-demo-skeleton"></span><span class="b2s-ai-demo-skeleton"></span><span class="b2s-ai-demo-skeleton is-short"></span>
                                                    <span class="b2s-ai-demo-hint"><?php esc_html_e('Your optimized caption will appear here.', 'blog2social'); ?></span>
                                                </span>
                                                <span class="b2s-ai-demo-status" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><?php echo wp_kses($b2sAiIconSparkles, $b2sAiIconAllowed); ?></svg>
                                                    <?php esc_html_e('Applying your AI template…', 'blog2social'); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <span class="screen-reader-text" aria-live="polite" data-b2s-ai-announce data-message="<?php esc_attr_e('Your preview text is ready.', 'blog2social'); ?>"></span>
                                </div>

                                <?php /* further settings of the real AI templates: visual hint only */ ?>
                                <div class="b2s-ai-tpl-more">
                                    <span class="b2s-ai-tpl-more-label" id="b2s-ai-tpl-more-label"><?php esc_html_e('Customize even more:', 'blog2social'); ?></span>
                                    <ul class="b2s-ai-tpl-more-list" aria-labelledby="b2s-ai-tpl-more-label">
                                        <?php foreach ($b2sAiTplMore as $b2sAiMoreItem) { ?>
                                            <li><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiMoreItem[1], $b2sAiIconAllowed); ?></svg><?php echo esc_html($b2sAiMoreItem[0]); ?></li>
                                        <?php } ?>
                                    </ul>
                                </div>

                                <div class="b2s-ai-templates-footer">
                                    <?php if ($b2sAiTplAccess) { ?>
                                        <a class="b2s-ai-btn b2s-ai-btn-primary" href="<?php echo esc_url($b2sAiNetworkPageUrl); ?>"><?php esc_html_e('Set up AI templates', 'blog2social'); ?></a>
                                    <?php } else { ?>
                                        <a class="b2s-ai-btn b2s-ai-btn-outline" href="<?php echo esc_url(B2S_Tools::getSupportLink('upgrade_version')); ?>" target="_blank" rel="noopener noreferrer">
                                            <?php esc_html_e('Upgrade to Smart', 'blog2social'); ?>
                                            <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'blog2social'); ?></span>
                                        </a>
                                    <?php } ?>
                                    <a class="b2s-ai-help-link" href="<?php echo esc_url($b2sAiTutorialYoutubeUrl); ?>" target="_blank" rel="noopener noreferrer" data-b2s-ai-video>
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconPlay, $b2sAiIconAllowed); ?></svg>
                                        <?php esc_html_e('Tutorial', 'blog2social'); ?>
                                    </a>
                                    <a class="b2s-ai-help-link" href="<?php echo esc_url($b2sAiFaqTemplatesUrl); ?>" target="_blank" rel="noopener noreferrer">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconBook, $b2sAiIconAllowed); ?></svg>
                                        <?php esc_html_e('Learn more', 'blog2social'); ?>
                                        <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'blog2social'); ?></span>
                                    </a>
                                </div>

                                <!-- Video modal (Bootstrap 3 modal as used in the plugin). YouTube is loaded only after "Play video"; the player is removed on close. -->
                                <div class="modal fade b2s-ai-video-modal" id="b2s-ai-video-modal" tabindex="-1" role="dialog" aria-labelledby="b2s-ai-video-modal-title" aria-hidden="true">
                                    <div class="modal-dialog modal-lg" role="document">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <button type="button" class="close" data-dismiss="modal" aria-label="<?php esc_attr_e('Close', 'blog2social'); ?>"><span aria-hidden="true">&times;</span></button>
                                                <h4 class="modal-title" id="b2s-ai-video-modal-title"><?php echo esc_html($b2sAiTutorialTitle); ?></h4>
                                            </div>
                                            <div class="modal-body">
                                                <div class="b2s-ai-video-frame" data-b2s-ai-video-frame>
                                                    <?php /* local preview image: no request to YouTube before the click */ ?>
                                                    <button type="button" class="b2s-ai-video-start" data-b2s-ai-video-start>
                                                        <img src="<?php echo esc_url($b2sAiTutorialThumb); ?>" width="800" height="450" alt="">
                                                        <span class="b2s-ai-video-play">
                                                            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconPlay, $b2sAiIconAllowed); ?></svg>
                                                            <?php esc_html_e('Play video', 'blog2social'); ?>
                                                        </span>
                                                    </button>
                                                </div>
                                                <p class="b2s-ai-video-note"><?php esc_html_e('The video is loaded from YouTube (youtube-nocookie.com) only when you start it.', 'blog2social'); ?></p>
                                            </div>
                                            <div class="modal-footer">
                                                <a class="b2s-ai-help-link" href="<?php echo esc_url($b2sAiTutorialYoutubeUrl); ?>" target="_blank" rel="noopener noreferrer">
                                                    <?php esc_html_e('Watch on YouTube', 'blog2social'); ?>
                                                    <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'blog2social'); ?></span>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </section>

                        <!-- ASSISTINI -->
                        <section class="b2s-ai-assistini" aria-labelledby="b2s-ai-assistini-title">
                            <div class="b2s-ai-assistini-copy">
                                <img class="b2s-ai-assistini-logo" src="<?php echo esc_url(plugins_url('/assets/images/ass/assistini-logo-white.png', B2S_PLUGIN_FILE)); ?>" width="500" height="173" alt="Assistini">
                                <h2 id="b2s-ai-assistini-title"><?php esc_html_e('Your AI toolkit for WordPress', 'blog2social'); ?></h2>
                                <p><?php esc_html_e('Create blog posts, images and podcasts. Optimize your content for SEO – directly in WordPress.', 'blog2social'); ?></p>
                                <ul class="b2s-ai-assistini-features">
                                    <li>
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></svg>
                                        <?php esc_html_e('AI Writing & SEO', 'blog2social'); ?>
                                    </li>
                                    <li>
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?php echo wp_kses($b2sAiIconImage, $b2sAiIconAllowed); ?></svg>
                                        <?php esc_html_e('AI Image Creation', 'blog2social'); ?>
                                    </li>
                                    <li>
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="9" y="3.5" width="6" height="11" rx="3"/><path d="M5.5 11.5a6.5 6.5 0 0 0 13 0M12 18v2.5"/></svg>
                                        <?php esc_html_e('AI Audio & Podcasts', 'blog2social'); ?>
                                    </li>
                                </ul>
                            </div>
                            <a class="b2s-ai-btn b2s-ai-btn-assistini" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url(B2S_Tools::getSupportLink('assistini_website')); ?>">
                                <?php esc_html_e('Discover Assistini', 'blog2social'); ?>
                                <span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'blog2social'); ?></span>
                            </a>
                        </section>

                    </div><!-- /b2s-ai-content -->
                </div><!-- /b2s-ai-page -->

                <div class="clearfix"></div>
            </div>

            <?php require_once (B2S_PLUGIN_DIR . 'views/b2s/html/sidebar.php'); ?>
        </div>
    </div>
    <div class="col-md-12">
        <?php
        $noLegend = 1;
        require_once (B2S_PLUGIN_DIR . 'views/b2s/html/footer.php');
        ?>
    </div>
</div>
