/**
 * Voice Form Filler v1.0
 * Web Speech API → Claude API → CF7 field auto-fill
 */
( function () {
    'use strict';

    // ── Check browser support ──────────────────────────────────────────────
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

    // ── Boot: init each voice UI on the page ──────────────────────────────
    function boot() {
        document.querySelectorAll( '.vff-voice-ui' ).forEach( initUI );
    }

    function initUI( ui ) {
        if ( ui._vff_init ) return;
        ui._vff_init = true;

        const micBtn      = ui.querySelector( '.vff-mic-btn' );
        const stopBtn     = ui.querySelector( '.vff-stop-btn' );
        const statusEl    = ui.querySelector( '.vff-status' );
        const transcriptEl= ui.querySelector( '.vff-transcript' );
        const transcriptTx= ui.querySelector( '.vff-transcript__text' );
        const progressBar = ui.querySelector( '.vff-progress__bar' );
        const progressWrap= ui.querySelector( '.vff-progress' );
        const messageEl   = ui.querySelector( '.vff-message' );

        // The form this UI is injected into
        const form = ui.closest( 'form' ) || ui.parentElement.querySelector( 'form' );

        // Field definitions (set by PHP via data attribute)
        let fields = [];
        try { fields = JSON.parse( ui.dataset.fields || '[]' ); } catch(e) {}

        let recognition = null;
        let finalTranscript = '';

        // ── Check API key ────────────────────────────────────────────────
        if ( ! VFF.has_api_key ) {
            showMessage( 'info', VFF.i18n.no_api_key );
            micBtn.disabled = true;
            micBtn.style.opacity = '0.5';
            return;
        }

        // ── Check browser support ────────────────────────────────────────
        if ( ! SpeechRecognition ) {
            showMessage( 'error', VFF.i18n.error_browser );
            micBtn.disabled = true;
            micBtn.style.opacity = '0.5';
            return;
        }

        // ── Mic button click: start recording ────────────────────────────
        micBtn.addEventListener( 'click', startRecording );
        stopBtn.addEventListener( 'click', stopRecording );

        function startRecording() {
            finalTranscript = '';
            hideMessage();

            recognition = new SpeechRecognition();
            recognition.continuous      = true;  // keep listening until stopped
            recognition.interimResults  = true;  // show partial results live
            recognition.lang            = VFF.language;
            recognition.maxAlternatives = 1;

            recognition.onstart = () => {
                setStatus( 'recording' );
                setStatusText( VFF.i18n.listening );
            };

            recognition.onresult = ( event ) => {
                let interim = '';
                for ( let i = event.resultIndex; i < event.results.length; i++ ) {
                    const transcript = event.results[i][0].transcript;
                    if ( event.results[i].isFinal ) {
                        finalTranscript += transcript + ' ';
                    } else {
                        interim += transcript;
                    }
                }
                // Show live preview of what's being heard
                setStatusText( '🎤 ' + ( finalTranscript + interim ).trim() );
            };

            recognition.onerror = ( event ) => {
                const errors = {
                    'no-speech':       'No speech detected. Please try again.',
                    'audio-capture':   'Microphone not found or permission denied.',
                    'not-allowed':     'Microphone permission denied. Please allow access.',
                    'network':         'Network error during speech recognition.',
                    'aborted':         '',
                };
                const msg = errors[ event.error ] || VFF.i18n.error_speech;
                if ( msg ) showMessage( 'error', msg );
                setStatus( 'idle' );
            };

            recognition.onend = () => {
                // If we have a transcript, send it to Claude
                if ( finalTranscript.trim() ) {
                    parseTranscript( finalTranscript.trim() );
                } else {
                    setStatus( 'idle' );
                    setStatusText( '' );
                }
            };

            recognition.start();
        }

        function stopRecording() {
            if ( recognition ) {
                recognition.stop(); // triggers onend → parseTranscript
            }
        }

        // ── Send transcript to server (Claude API) ────────────────────────
        async function parseTranscript( transcript ) {
            setStatus( 'processing' );
            setStatusText( VFF.i18n.processing );
            showProgress( true );

            // Show transcript preview
            if ( transcriptEl && transcriptTx ) {
                transcriptTx.textContent = transcript;
                transcriptEl.style.display = '';
            }

            try {
                const body = new URLSearchParams( {
                    action:     'vff_parse',
                    nonce:      VFF.nonce,
                    transcript: transcript,
                    fields:     JSON.stringify( fields ),
                } );

                const resp = await fetch( VFF.ajax_url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body:    body.toString(),
                } );

                const data = await resp.json();

                if ( ! data.success ) {
                    throw new Error( data.data?.message || VFF.i18n.error_parse );
                }

                fillForm( data.data.fields );

            } catch ( err ) {
                showMessage( 'error', err.message || VFF.i18n.error_parse );
                setStatus( 'idle' );
            } finally {
                showProgress( false );
            }
        }

        // ── Fill CF7 form fields with extracted values ────────────────────
        function fillForm( fieldValues ) {
            setStatusText( VFF.i18n.filling );
            let filled = 0;

            for ( const [ name, value ] of Object.entries( fieldValues ) ) {
                if ( ! value ) continue;

                // CF7 inputs are named: "your-name", "your-email" etc.
                const selector = `[name="${CSS.escape(name)}"]`;
                const el = form ? form.querySelector( selector ) : document.querySelector( selector );

                if ( ! el ) continue;

                // Fill based on input type
                const tag = el.tagName.toLowerCase();
                if ( tag === 'textarea' ) {
                    el.value = value;
                } else if ( tag === 'select' ) {
                    // Try to match option by value or text
                    const opts = Array.from( el.options );
                    const match = opts.find( o =>
                        o.value.toLowerCase() === value.toLowerCase() ||
                        o.text.toLowerCase()  === value.toLowerCase()
                    );
                    if ( match ) el.value = match.value;
                } else if ( el.type === 'checkbox' || el.type === 'radio' ) {
                    // For checkbox/radio, check if value matches
                    const group = form
                        ? form.querySelectorAll( `[name="${CSS.escape(name)}"]` )
                        : document.querySelectorAll( `[name="${CSS.escape(name)}"]` );
                    group.forEach( input => {
                        input.checked = input.value.toLowerCase() === value.toLowerCase();
                    } );
                } else {
                    el.value = value;
                }

                // Dispatch events so CF7 validation and React-style inputs update
                el.dispatchEvent( new Event( 'input',  { bubbles: true } ) );
                el.dispatchEvent( new Event( 'change', { bubbles: true } ) );

                // Visual feedback — flash green
                el.classList.add( 'vff-field-filled' );
                setTimeout( () => el.classList.remove( 'vff-field-filled' ), 3000 );

                filled++;
            }

            if ( filled > 0 ) {
                setStatus( 'done' );
                setStatusText( '' );
                showMessage( 'success', `${VFF.i18n.done} (${filled} field${filled > 1 ? 's' : ''} filled)` );
                // Reset button after 4s
                setTimeout( () => setStatus( 'idle' ), 4000 );
            } else {
                setStatus( 'idle' );
                showMessage( 'info', 'No matching fields found. Try speaking more clearly.' );
            }
        }

        // ── UI helpers ────────────────────────────────────────────────────
        function setStatus( state ) {
            micBtn.classList.remove( 'vff-recording', 'vff-processing', 'vff-done' );
            stopBtn.style.display = 'none';
            micBtn.disabled = false;

            if ( state === 'recording' ) {
                micBtn.classList.add( 'vff-recording' );
                stopBtn.style.display = '';
                micBtn.querySelector( '.vff-mic-label' ).textContent = 'Listening...';
            } else if ( state === 'processing' ) {
                micBtn.classList.add( 'vff-processing' );
                micBtn.querySelector( '.vff-mic-label' ).textContent = 'Processing...';
                micBtn.disabled = true;
            } else if ( state === 'done' ) {
                micBtn.classList.add( 'vff-done' );
                micBtn.querySelector( '.vff-mic-label' ).textContent = 'Done!';
            } else {
                micBtn.querySelector( '.vff-mic-label' ).textContent = VFF.button_label;
            }
        }

        function setStatusText( text ) {
            if ( statusEl ) statusEl.textContent = text;
        }

        function showProgress( on ) {
            if ( ! progressWrap || ! progressBar ) return;
            progressWrap.style.display = on ? '' : 'none';
            progressBar.className = on ? 'vff-progress__bar vff-indeterminate' : 'vff-progress__bar';
        }

        function showMessage( type, text ) {
            if ( ! messageEl ) return;
            messageEl.className = `vff-message vff-message--${type}`;
            messageEl.textContent = text;
            messageEl.style.display = '';
        }

        function hideMessage() {
            if ( messageEl ) messageEl.style.display = 'none';
        }
    }

    // Boot on DOM ready
    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', boot );
    } else {
        boot();
    }

    // Re-init if CF7 reloads the form via AJAX after submission
    document.addEventListener( 'wpcf7mailsent',   boot );
    document.addEventListener( 'wpcf7invalid',    boot );

} )();
