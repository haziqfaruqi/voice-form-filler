<?php
defined( 'ABSPATH' ) || exit;

class VFF_Settings {

    const OPTION_KEY = 'vff_settings';

    public static function register_menu() {
        add_options_page(
            'Voice Form Filler',
            'Voice Form Filler',
            'manage_options',
            'vff-settings',
            [ self::class, 'render_page' ]
        );
    }

    public static function register_settings() {
        register_setting( 'vff_settings_group', self::OPTION_KEY, [
            'sanitize_callback' => [ self::class, 'sanitize' ],
        ] );
    }

    public static function sanitize( $input ) {
        return [
            'claude_api_key'   => sanitize_text_field( $input['claude_api_key']   ?? '' ),
            'button_label'     => sanitize_text_field( $input['button_label']     ?? 'Speak to Fill' ),
            'button_position'  => sanitize_text_field( $input['button_position']  ?? 'before' ),
            'language'         => sanitize_text_field( $input['language']         ?? 'en-MY' ),
            'primary_color'    => sanitize_hex_color(  $input['primary_color']    ?? '#6d28d9' ),
            'show_transcript'  => ! empty( $input['show_transcript'] ),
        ];
    }

    public static function get( $key = null, $default = null ) {
        $opts = wp_parse_args( get_option( self::OPTION_KEY, [] ), [
            'claude_api_key'  => '',
            'button_label'    => 'Speak to Fill',
            'button_position' => 'before',
            'language'        => 'en-MY',
            'primary_color'   => '#6d28d9',
            'show_transcript' => true,
        ] );
        return $key ? ( $opts[ $key ] ?? $default ) : $opts;
    }

    public static function render_page() {
        $opts = self::get();
        $has_key = ! empty( $opts['claude_api_key'] );
        ?>
        <div class="wrap">
            <h1>Voice Form Filler — Settings</h1>

            <?php if ( ! $has_key ) : ?>
            <div class="notice notice-warning">
                <p><strong>Claude API key required.</strong> Get yours at <a href="https://console.anthropic.com" target="_blank">console.anthropic.com</a> → API Keys.</p>
            </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields( 'vff_settings_group' ); ?>

                <h2>API Configuration</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="vff_key">Claude API Key</label></th>
                        <td>
                            <input type="password" id="vff_key"
                                name="<?php echo self::OPTION_KEY; ?>[claude_api_key]"
                                value="<?php echo esc_attr( $opts['claude_api_key'] ); ?>"
                                class="regular-text" autocomplete="off">
                            <p class="description">Stored encrypted. Never shared with the browser.</p>
                        </td>
                    </tr>
                </table>

                <h2>Voice Button</h2>
                <table class="form-table">
                    <tr>
                        <th><label>Button Label</label></th>
                        <td><input type="text" name="<?php echo self::OPTION_KEY; ?>[button_label]"
                            value="<?php echo esc_attr( $opts['button_label'] ); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label>Button Position</label></th>
                        <td>
                            <select name="<?php echo self::OPTION_KEY; ?>[button_position]">
                                <option value="before" <?php selected( $opts['button_position'], 'before' ); ?>>Before the form</option>
                                <option value="after"  <?php selected( $opts['button_position'], 'after'  ); ?>>After the form</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>Speech Language</label></th>
                        <td>
                            <select name="<?php echo self::OPTION_KEY; ?>[language]">
                                <?php foreach ( [
                                    'en-MY' => 'English (Malaysia)',
                                    'en-US' => 'English (US)',
                                    'en-GB' => 'English (UK)',
                                    'ms-MY' => 'Bahasa Malaysia',
                                    'zh-CN' => 'Chinese (Simplified)',
                                    'ta-IN' => 'Tamil',
                                ] as $code => $label ) : ?>
                                <option value="<?php echo $code; ?>" <?php selected( $opts['language'], $code ); ?>><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label>Accent Color</label></th>
                        <td><input type="color" name="<?php echo self::OPTION_KEY; ?>[primary_color]"
                            value="<?php echo esc_attr( $opts['primary_color'] ); ?>"></td>
                    </tr>
                    <tr>
                        <th><label>Show Transcript</label></th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo self::OPTION_KEY; ?>[show_transcript]"
                                    value="1" <?php checked( $opts['show_transcript'] ); ?>>
                                Show what the user said below the form
                            </label>
                        </td>
                    </tr>
                </table>

                <h2>How to Use</h2>
                <table class="form-table">
                    <tr>
                        <th>Shortcode</th>
                        <td>
                            <p>Place any CF7 shortcode normally. The voice button is injected automatically:</p>
                            <code>[contact-form-7 id="123" title="Contact Form"]</code>
                            <p class="description" style="margin-top:8px">The plugin detects all CF7 field names in the form and sends them to Claude so it knows what to fill.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Example Speech</th>
                        <td>
                            <p>For a form with fields <code>your-name</code>, <code>your-email</code>, <code>your-message</code>:</p>
                            <blockquote style="border-left:3px solid #6d28d9;padding-left:12px;color:#555">
                                "My name is Haziq, email is haziq@gmail.com, and my message is I need a quote for web development"
                            </blockquote>
                            <p class="description">Claude maps this to the correct fields automatically.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button( 'Save Settings' ); ?>
            </form>
        </div>
        <?php
    }
}
