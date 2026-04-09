<?php
defined( 'ABSPATH' ) || exit;

class VFF_Parser {

    /**
     * AJAX handler: receives transcript + field list, calls Claude, returns filled values.
     */
    public static function handle_ajax() {
        check_ajax_referer( 'vff_nonce', 'nonce' );

        $transcript = sanitize_textarea_field( $_POST['transcript'] ?? '' );
        $fields_raw = $_POST['fields'] ?? '[]';

        // Decode and sanitize fields list
        $fields = json_decode( stripslashes( $fields_raw ), true );
        if ( ! is_array( $fields ) || empty( $fields ) ) {
            wp_send_json_error( [ 'message' => 'No form fields provided.' ] );
        }
        if ( empty( $transcript ) ) {
            wp_send_json_error( [ 'message' => 'Empty transcript.' ] );
        }

        $api_key = VFF_Settings::get( 'claude_api_key' );
        if ( empty( $api_key ) ) {
            wp_send_json_error( [ 'message' => 'Claude API key not configured. Go to Settings → Voice Form Filler.' ] );
        }

        $result = self::call_claude( $transcript, $fields, $api_key );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }

        wp_send_json_success( [
            'fields'     => $result,
            'transcript' => $transcript,
        ] );
    }

    /**
     * Call Claude API with the transcript and a description of the form fields.
     * Returns an associative array: [ 'field-name' => 'extracted value', ... ]
     */
    private static function call_claude( $transcript, $fields, $api_key ) {
        // Build a clear field list for the prompt
        $field_descriptions = [];
        foreach ( $fields as $f ) {
            $req  = $f['required'] ? ' (required)' : '';
            $type = $f['type'];
            $field_descriptions[] = "- Field name: \"{$f['name']}\" | Label: \"{$f['label']}\" | Type: {$type}{$req}";
        }
        $fields_text = implode( "\n", $field_descriptions );

        // Extract just field names for the JSON schema
        $field_names = array_column( $fields, 'name' );
        $schema_keys = '"' . implode( '", "', $field_names ) . '"';

        $system_prompt = <<<PROMPT
You are a form-filling assistant. The user has spoken a message and you must extract the relevant information to fill in the form fields below.

FORM FIELDS:
{$fields_text}

RULES:
1. Return ONLY a valid JSON object — no explanation, no markdown, no code fences.
2. Keys must exactly match the field names listed above.
3. For fields you cannot find a value for, use an empty string "".
4. For email fields, extract and clean the email address.
5. For phone fields, extract the phone number.
6. For message/textarea fields, use the natural language content the user wants to convey.
7. Do not invent information that wasn't in the speech.
8. The JSON must contain ALL field keys: {$schema_keys}
PROMPT;

        $response = wp_remote_post( 'https://api.anthropic.com/v1/messages', [
            'timeout' => 30,
            'headers' => [
                'x-api-key'         => $api_key,
                'anthropic-version' => '2023-06-01',
                'content-type'      => 'application/json',
            ],
            'body' => json_encode( [
                'model'      => 'claude-haiku-4-5-20251001', // fast + cheap for this task
                'max_tokens' => 500,
                'system'     => $system_prompt,
                'messages'   => [
                    [ 'role' => 'user', 'content' => "Speech transcript: \"{$transcript}\"" ],
                ],
            ] ),
        ] );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'api_error', 'Could not reach Claude API: ' . $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 ) {
            $msg = $body['error']['message'] ?? 'Unknown API error (HTTP ' . $code . ')';
            return new WP_Error( 'api_error', $msg );
        }

        // Extract the text content from Claude's response
        $text = '';
        foreach ( $body['content'] ?? [] as $block ) {
            if ( $block['type'] === 'text' ) {
                $text .= $block['text'];
            }
        }

        // Parse the JSON — strip any accidental markdown fences
        $text    = trim( $text );
        $text    = preg_replace( '/^```(?:json)?\s*/i', '', $text );
        $text    = preg_replace( '/\s*```$/', '', $text );
        $parsed  = json_decode( $text, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return new WP_Error( 'parse_error', 'Claude returned invalid JSON. Raw: ' . substr( $text, 0, 200 ) );
        }

        // Sanitize all values
        $clean = [];
        foreach ( $fields as $f ) {
            $name         = $f['name'];
            $val          = $parsed[ $name ] ?? '';
            $clean[$name] = sanitize_text_field( (string) $val );
        }

        return $clean;
    }
}
