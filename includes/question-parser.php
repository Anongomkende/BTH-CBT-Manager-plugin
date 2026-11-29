
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Clean extracted document text without destroying question numbering.
 */
function bth_cbt_clean_import_text( $text ) {
    $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $text = preg_replace( '/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $text );
    $text = str_replace(
        array( "\xC2\xA0", "\r\n", "\r" ),
        array( ' ', "\n", "\n" ),
        $text
    );

    $text = preg_replace( '/https?:\/\/\S+/i', '', $text );
    $text = preg_replace( '/www\.\S+/i', '', $text );
    $text = preg_replace( '/\b[a-z0-9-]+\.(?:com|org|net|edu|gov|ng|info|co|io|biz|app)\b(?:\/\S*)?/i', '', $text );

    $text = preg_replace(
        '/From\s+the\s+words\s+or\s+groups\s+of\s+words\s+lettered\s+A\s+to\s+D,?\s+choose\s+the\s+words\s+or\s+group\s+of\s+words\s+that\s+best\s+completes\s+each\s+of\s+the\s+following\s+sentences\.?/i',
        '',
        $text
    );

    $text = preg_replace(
        '/^(?:download|powered by|visit us|subscribe to|follow us|advertisement|sponsored by)[^\n]*/im',
        '',
        $text
    );

    $text = preg_replace( '/---\s*page\s*\d+\s*---/i', '', $text );

    $text = preg_replace(
        '/download\s+[^.]*?(?:software|app|application|questions|past questions)/i',
        '',
        $text
    );

    $text = preg_replace( '/[ \t]+/', ' ', $text );
    $text = preg_replace( '/\n{3,}/', "\n\n", $text );

    return trim( $text );
}

/**
 * Recognize answer-key headings.
 */
function bth_cbt_is_answer_key_heading( $line ) {
    return (bool) preg_match(
        '/^(?:answer\s*keys?|answers|correct\s*answers|correct\s*answer\s*keys?|solution\s*keys?|objective\s*answers|objective\s*answer\s*keys?|keys|key\s*to\s*(?:the\s*)?questions|key\s*to\s*answers|answers?\s*to\s*(?:the\s*)?questions|correct\s*options|official\s*answers)\s*(?::\s*(.*))?$/i',
        trim( $line )
    );
}

/**
 * Recognize year/exam section headings so numbering can restart.
 */
function bth_cbt_is_question_section_heading( $line ) {
    return (bool) preg_match(
        '/^(?:UTME|JAMB|WAEC|NECO)\s+\d{4}\b.*(?:QUESTIONS|QUESTION PAPER)/i',
        trim( $line )
    );
}

/**
 * Merge answer-key entries without renumbering numeric question keys.
 *
 * IMPORTANT:
 * Do not use array_merge() for these arrays. PHP renumbers numeric keys.
 */
function bth_cbt_merge_answer_key_entries( $existing, $incoming ) {
    if ( ! is_array( $existing ) ) {
        $existing = array();
    }

    if ( ! is_array( $incoming ) ) {
        return $existing;
    }

    foreach ( $incoming as $question_number => $answer_letter ) {
        $question_number = absint( $question_number );
        $answer_letter   = strtoupper( sanitize_text_field( $answer_letter ) );

        if (
            $question_number > 0 &&
            in_array( $answer_letter, array( 'A', 'B', 'C', 'D', 'E' ), true )
        ) {
            $existing[ $question_number ] = $answer_letter;
        }
    }

    return $existing;
}

/**
 * Extract numbered answer pairs from answer-key text.
 */
function bth_cbt_extract_answer_key_entries( $line ) {
    $line = trim( $line );

    if ( '' === $line ) {
        return array();
    }

    $line = preg_replace( '/\b(?:Q|QUESTION)\s*(\d{1,3})\b/i', '$1', $line );

    // Supports: 1 B, 1. B, 1-B, 1:B, 1B and multiple pairs.
    preg_match_all(
        '/(?<!\d)(\d{1,3})\s*[.)\-:]?\s*([A-E])(?=\s|$|[,;|])/i',
        $line,
        $matches,
        PREG_SET_ORDER
    );

    if ( empty( $matches ) ) {
        return array();
    }

    $remaining = preg_replace(
        '/(?<!\d)\d{1,3}\s*[.)\-:]?\s*[A-E](?=\s|$|[,;|])/i',
        '',
        $line
    );

    $remaining = preg_replace( '/[\s,;|]+/', '', $remaining );

    // Reject unrelated text to avoid interpreting question text as an answer key.
    if ( '' !== $remaining ) {
        return array();
    }

    $answers = array();

    foreach ( $matches as $match ) {
        $number = absint( $match[1] );
        $letter = strtoupper( $match[2] );

        if (
            $number > 0 &&
            in_array( $letter, array( 'A', 'B', 'C', 'D', 'E' ), true )
        ) {
            $answers[ $number ] = $letter;
        }
    }

    return $answers;
}

/**
 * Apply key answers to questions in the matching document section.
 */
function bth_cbt_apply_answer_key_to_questions( &$questions, $answer_key, $group_id ) {
    if ( empty( $answer_key ) ) {
        return;
    }

    foreach ( $questions as &$question ) {
        if (
            isset( $question['_group'] ) &&
            $question['_group'] === $group_id
        ) {
            $number = absint( $question['number'] );

            if (
                empty( $question['correct_answer'] ) &&
                isset( $answer_key[ $number ] )
            ) {
                $question['correct_answer'] = $answer_key[ $number ];
                $question['answer_source']  = 'answer_key';
            }
        }
    }

    unset( $question );
}

/**
 * Separate inline options and numbered questions before parsing.
 */
function bth_cbt_normalize_question_document( $text ) {

    // Convert prose answer statements before option splitting.
    $text = preg_replace(
        '/\s*The\s+correct\s+answer\s+is\s+([A-E])\.?/i',
        "\nANSWER: $1",
        $text
    );

    // Put A./A)/ (A) options on separate lines.
    $text = preg_replace(
        '/\s+(?=(?:\([A-E]\)|[A-E][.)])\s+)/i',
        "\n",
        $text
    );

    // Split numbered questions appearing inline.
    $text = preg_replace(
        '/(?<=\s)(\d{1,3})\s*[.)]\s+(?=[A-Z("\'])/m',
        "\n$1. ",
        $text
    );

    // Split explicit Question N markers.
    $text = preg_replace(
        '/(?<!^)(?<!\n)\s+(Question\s+\d{1,3}\s*[.)]?\s*)/i',
        "\n$1",
        $text
    );

    return $text;
}

/**
 * Convert parsed text into safe basic HTML for rich-content storage.
 */
function bth_cbt_import_text_to_html( $text ) {
    $text = trim( (string) $text );

    if ( '' === $text ) {
        return '';
    }

    $paragraphs = preg_split( '/\n{2,}/', $text );
    $html       = array();

    foreach ( $paragraphs as $paragraph ) {
        $paragraph = trim( $paragraph );

        if ( '' === $paragraph ) {
            continue;
        }

        if ( false !== strpos( $paragraph, '|' ) ) {
            $rows  = preg_split( '/\n/', $paragraph );
            $table = '<table class="bth-cbt-import-table"><tbody>';

            foreach ( $rows as $row ) {
                $cells = array_map( 'trim', explode( '|', $row ) );

                $table .= '<tr>';

                foreach ( $cells as $cell ) {
                    $table .= '<td>' . esc_html( $cell ) . '</td>';
                }

                $table .= '</tr>';
            }

            $html[] = $table . '</tbody></table>';
        } else {
            $html[] = '<p>' . nl2br( esc_html( $paragraph ) ) . '</p>';
        }
    }

    return implode( '', $html );
}

/**
 * Parse extracted document text into structured questions and match answer keys.
 */
function bth_cbt_parse_question_text( $text ) {

    $text  = bth_cbt_clean_import_text( $text );
    $text  = bth_cbt_normalize_question_document( $text );
    $lines = preg_split( '/\n/', $text );

    $questions          = array();
    $answer_key         = array();
    $current_question   = null;
    $current_option     = null;
    $reading_answer_key = false;
    $group_id           = 0;

    foreach ( $lines as $line ) {
        $line = trim( $line );

        if ( '' === $line ) {
            continue;
        }

        /*
         * New year/section:
         * Match answer keys only to questions in that section.
         */
        if ( bth_cbt_is_question_section_heading( $line ) ) {

            bth_cbt_apply_answer_key_to_questions(
                $questions,
                $answer_key,
                $group_id
            );

            $group_id++;
            $answer_key         = array();
            $reading_answer_key = false;
            $current_question   = null;
            $current_option     = null;

            continue;
        }

        /*
         * Answer-key heading, optionally containing entries on the same line.
         */
        if ( bth_cbt_is_answer_key_heading( $line ) ) {

            $reading_answer_key = true;
            $current_question   = null;
            $current_option     = null;

            if (
                preg_match(
                    '/^(?:answer\s*keys?|answers|correct\s*answers|correct\s*answer\s*keys?|solution\s*keys?|objective\s*answers|objective\s*answer\s*keys?|keys|key\s*to\s*(?:the\s*)?questions|key\s*to\s*answers|answers?\s*to\s*(?:the\s*)?questions|correct\s*options|official\s*answers)\s*(?::\s*(.*))?$/i',
                    $line,
                    $heading_matches
                )
            ) {
                if ( ! empty( $heading_matches[1] ) ) {
                    $answer_key = bth_cbt_merge_answer_key_entries(
                        $answer_key,
                        bth_cbt_extract_answer_key_entries( $heading_matches[1] )
                    );
                }
            }

            continue;
        }

        /*
         * While reading a key, only accept recognized answer-pair lines.
         */
        if ( $reading_answer_key ) {

            $detected = bth_cbt_extract_answer_key_entries( $line );

            if ( ! empty( $detected ) ) {
                $answer_key = bth_cbt_merge_answer_key_entries(
                    $answer_key,
                    $detected
                );
            }

            continue;
        }

        // Ignore standalone section labels such as Options.
        if (
            preg_match(
                '/^(?:options|question paper|objective questions|section [a-z])\s*:?$/i',
                $line
            )
        ) {
            continue;
        }

        /*
         * Start a new numbered question.
         * Accept Question 1 without punctuation.
         */
        if (
            preg_match(
                '/^(?:Question\s*)?(\d{1,3})\s*(?:[.)\:]\s*)?(.*)$/i',
                $line,
                $matches
            ) &&
            (
                preg_match( '/^Question\s*\d+/i', $line ) ||
                preg_match( '/^\d{1,3}\s*[.)\:]\s+/', $line )
            )
        ) {

            $number        = absint( $matches[1] );
            $question_text = trim( $matches[2] );

            $question_text = preg_replace(
                '/^From the words or groups of words lettered A to D, choose the words or group of words that best completes each of the following sentences\.?\s*/i',
                '',
                $question_text
            );

            $questions[] = array(
                'number'         => $number,
                'question'       => trim( $question_text ),
                'question_html'  => '',
                'content_type'   => 'text',
                'options'        => array(
                    'A' => '',
                    'B' => '',
                    'C' => '',
                    'D' => '',
                    'E' => '',
                ),
                'options_html'   => array(
                    'A' => '',
                    'B' => '',
                    'C' => '',
                    'D' => '',
                    'E' => '',
                ),
                'correct_answer' => '',
                'explanation'    => '',
                '_group'         => $group_id,
            );

            $current_question = end( $questions );
            $current_option   = null;

            continue;
        }

        /*
         * Detect options in A. / A) / (A) formats.
         */
        if (
            null !== $current_question &&
            preg_match(
                '/^\s*(?:\(([A-E])\)|([A-E])[.)])\s*(.*)$/i',
                $line,
                $matches
            )
        ) {

            $letter = ! empty( $matches[1] )
                ? strtoupper( $matches[1] )
                : strtoupper( $matches[2] );

            $index = count( $questions ) - 1;

            $questions[ $index ]['options'][ $letter ] = trim( $matches[3] );

            $current_option = $letter;

            continue;
        }

        /*
         * Explicit answer attached to an individual question.
         */
        if (
            null !== $current_question &&
            preg_match(
                '/^(?:the\s+)?(?:correct\s*answer\s*(?:is)?|answer|ans)\s*[:\-]?\s*([A-E])\s*\.?$/i',
                $line,
                $matches
            )
        ) {

            $index = count( $questions ) - 1;

            $questions[ $index ]['correct_answer'] = strtoupper( $matches[1] );
            $questions[ $index ]['answer_source']  = 'inline';

            $current_option = null;

            continue;
        }

        /*
         * Answer-key pairs without a heading are accepted only
         * if the entire line is a recognized key.
         */
        $detected = bth_cbt_extract_answer_key_entries( $line );

        if ( ! empty( $detected ) ) {

            $answer_key = bth_cbt_merge_answer_key_entries(
                $answer_key,
                $detected
            );

            continue;
        }

        // Remove repeated exam instructions wherever OCR placed them.
        $line = preg_replace(
            '/^From the words or groups of words lettered A to D, choose the words or group of words that best completes each of the following sentences\.?\s*/i',
            '',
            $line
        );

        if ( '' === trim( $line ) ) {
            continue;
        }

        /*
         * Continuation text belongs to the current question or option.
         */
        if ( null !== $current_question ) {

            $index = count( $questions ) - 1;

            if ( null !== $current_option ) {
                $questions[ $index ]['options'][ $current_option ] .= "\n" . $line;
            } else {
                $questions[ $index ]['question'] .= "\n" . $line;
            }
        }
    }

    /*
     * Apply the final section's answer key.
     */
    bth_cbt_apply_answer_key_to_questions(
        $questions,
        $answer_key,
        $group_id
    );

    /*
     * Normalize question and option fields.
     */
    foreach ( $questions as &$question ) {

        $question['question'] = trim(
            preg_replace( '/[ \t]+/', ' ', $question['question'] )
        );

        $question['question_html'] = bth_cbt_import_text_to_html(
            $question['question']
        );

        foreach ( $question['options'] as $letter => $option ) {

            $question['options'][ $letter ] = trim(
                preg_replace( '/[ \t]+/', ' ', $option )
            );

            $question['options_html'][ $letter ] = bth_cbt_import_text_to_html(
                $question['options'][ $letter ]
            );
        }

        if (
            ! in_array(
                $question['correct_answer'],
                array( 'A', 'B', 'C', 'D', 'E' ),
                true
            )
        ) {
            $question['correct_answer'] = '';
        }

        $question['answer_status'] = empty( $question['correct_answer'] )
            ? 'unverified'
            : (
                'answer_key' === ( $question['answer_source'] ?? '' )
                    ? 'auto_matched'
                    : 'manually_entered'
            );

        /*
         * Build review flags.
         */
        $question['review_flags'] = array();

        if ( '' === trim( $question['question'] ) ) {
            $question['review_flags'][] = 'missing_question_text';
        }

        foreach ( array( 'A', 'B', 'C', 'D' ) as $option_letter ) {
            if ( '' === trim( $question['options'][ $option_letter ] ) ) {
                $question['review_flags'][] = 'missing_option_' . $option_letter;
            }
        }

        if (
            'E' === ( $question['correct_answer'] ?? '' ) &&
            '' === trim( $question['options']['E'] ?? '' )
        ) {
            $question['review_flags'][] = 'missing_option_E';
        }

        if ( empty( $question['correct_answer'] ) ) {
            $question['review_flags'][] = 'answer_not_matched';
        }

        if (
            preg_match(
                '/\[(?:diagram|image|chart|figure|table)\b[^\]]*\]/i',
                $question['question']
            )
        ) {
            $question['review_flags'][] = 'rich_content_placeholder_detected';
        }

        $question['needs_review'] = ! empty( $question['review_flags'] );

        unset( $question['_group'] );
    }

    unset( $question );

    /*
     * Preserve questions even when an answer key is absent.
     */
    $questions = array_filter(
        $questions,
        function( $question ) {
            return ! empty( $question['question'] ) || ! empty( $question['number'] );
        }
    );

    return array_values( $questions );
}

/**
 * AJAX: parse saved extracted text.
 */
function bth_cbt_parse_questions_ajax() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error(
            array( 'message' => 'Permission denied.' ),
            403
        );
    }

    $import_id = isset( $_POST['import_id'] )
        ? sanitize_text_field( wp_unslash( $_POST['import_id'] ) )
        : '';

    $nonce = isset( $_POST['nonce'] )
        ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) )
        : '';

    // This action matches the nonce generated in import-questions.php.
    if ( ! wp_verify_nonce( $nonce, 'bth_cbt_parse_questions' ) ) {
        wp_send_json_error(
            array(
                'message' => 'Security verification failed. Please refresh the page and try again.',
            ),
            403
        );
    }

    if ( '' === $import_id ) {
        wp_send_json_error(
            array( 'message' => 'Import session ID is missing.' ),
            400
        );
    }

    $import_data = get_transient( 'bth_cbt_import_' . $import_id );

    if (
        ! $import_data ||
        empty( $import_data['user_id'] ) ||
        (int) $import_data['user_id'] !== get_current_user_id()
    ) {
        wp_send_json_error(
            array(
                'message' => 'Import session expired or unavailable. Please upload the document again.',
            ),
            404
        );
    }

    $extracted_text = get_transient( 'bth_cbt_extracted_' . $import_id );

    if ( empty( $extracted_text ) ) {
        wp_send_json_error(
            array(
                'message' => 'Please extract and save the document text first.',
            ),
            400
        );
    }

    $questions = bth_cbt_parse_question_text( $extracted_text );

    if ( empty( $questions ) ) {
        wp_send_json_error(
            array(
                'message' => 'No questions could be recognized. Please check the extracted text and question format.',
            ),
            400
        );
    }

    set_transient(
        'bth_cbt_parsed_questions_' . $import_id,
        $questions,
        HOUR_IN_SECONDS
    );

    wp_send_json_success(
        array(
            'questions' => $questions,
            'count'     => count( $questions ),
        )
    );
}

add_action(
    'wp_ajax_bth_cbt_parse_questions',
    'bth_cbt_parse_questions_ajax'
);
