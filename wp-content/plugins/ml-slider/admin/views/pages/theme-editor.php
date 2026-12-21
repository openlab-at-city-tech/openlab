<?php if (!defined('ABSPATH')) {
    die('No direct access.');
} ?>

<div class="metaslider-ui metaslider metaslider_themeEditor">
    <div class="wrap">
        <h1 class="screen-reader-text"><?php esc_html_e('Theme Editor', 'ml-slider'); ?></h1>
        <div class="metaslider-start mt-16">
            <div class="metaslider-welcome">
                <div class="welcome-panel-content items-center">
                    <h2>
                        <?php esc_html_e( 'Introducing the Theme Editor in MetaSlider Slideshow Pro', 'ml-slider' ); ?>
                    </h2>
                </div>
                <div class="welcome-panel-content" style="min-height:270px;">
                    <div class="ms-panel-container items-center">
                        <div>
                            <p>
                                <img src="<?php echo esc_url( METASLIDER_ADMIN_ASSETS_URL . 'images/hero-theme-editor.jpg' ) ?>" alt="<?php esc_attr_e( 'Theme Editor', 'ml-slider' ); ?>">
                            </p>
                        </div>
                        <div>
                            <h3 class="ms-heading leading-tight">
                                <?php esc_html_e( 'Create your own MetaSlider Themes', 'ml-slider' ); ?>
                            </h3>
                            <p>
                                <?php esc_html_e( 'The Theme Editor is an easy and powerful way to design themes that exactly match your site.', 'ml-slider' ); ?>
                            </p>
                            <p>
                                <?php esc_html_e( 'The Theme Editor allows you to customize almost every aspect of your slideshow themes. You can change the arrows, navigation, captions, Play / Pause button, and other slideshow details.', 'ml-slider' ); ?>
                            </p>
                            <p>
                                <?php esc_html_e( 'Upgrade to MetaSlider Slideshow Pro and you can create a beautiful WordPress slideshow in minutes.', 'ml-slider' ); ?>
                            </p>
                            <p>
                                <a href="https://www.metaslider.com/upgrade?utm_source=lite&utm_medium=banner&utm_campaign=pro" class="ml-upgrade-button w-auto" target="_blank" aria-label="<?php esc_attr_e( 'Upgrade now', 'ml-slider' ); ?>">
                                    <?php esc_html_e( 'Upgrade now', 'ml-slider' ); ?>
                                </a>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div> 
</div>
