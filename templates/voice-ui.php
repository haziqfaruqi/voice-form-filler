<?php defined( 'ABSPATH' ) || exit; ?>
<div
    class="vff-voice-ui"
    data-fields="<?php echo $fields_json; ?>"
    style="--vff-color: <?php echo $color; ?>;"
>
    <div class="vff-bar">

        <!-- Mic button -->
        <button type="button" class="vff-mic-btn" aria-label="<?php echo $label; ?>">
            <span class="vff-mic-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                    <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                    <line x1="12" y1="19" x2="12" y2="23"/>
                    <line x1="8"  y1="23" x2="16" y2="23"/>
                </svg>
            </span>
            <span class="vff-mic-label"><?php echo $label; ?></span>
            <!-- Pulse rings shown while recording -->
            <span class="vff-pulse vff-pulse--1" aria-hidden="true"></span>
            <span class="vff-pulse vff-pulse--2" aria-hidden="true"></span>
        </button>

        <!-- Status text -->
        <span class="vff-status" aria-live="polite"></span>

        <!-- Stop button (shown while recording) -->
        <button type="button" class="vff-stop-btn" style="display:none" aria-label="Stop recording">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                <rect x="4" y="4" width="16" height="16" rx="2"/>
            </svg>
            Stop
        </button>
    </div>

    <!-- Transcript preview (shown after speech, if enabled) -->
    <?php if ( $opts['show_transcript'] ) : ?>
    <div class="vff-transcript" style="display:none">
        <span class="vff-transcript__label">You said:</span>
        <span class="vff-transcript__text"></span>
    </div>
    <?php endif; ?>

    <!-- Progress bar -->
    <div class="vff-progress" style="display:none">
        <div class="vff-progress__bar"></div>
    </div>

    <!-- Error/success message -->
    <div class="vff-message" style="display:none" role="alert"></div>
</div>
