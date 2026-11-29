
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Allow safe question content including tables, images and formatting.
 *
 * This supports richer imported questions while preventing unsafe HTML.
 */
function bth_cbt_allowed_question_html() {

    $allowed_html = wp_kses_allowed_html( 'post' );

    /*
     * Table elements.
     */
    $allowed_html['table'] = array(
        'class'       => true,
        'style'       => true,
        'border'      => true,
        'cellpadding'  => true,
        'cellspacing'  => true,
        'width'       => true,
    );

    $allowed_html['thead'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['tbody'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['tfoot'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['tr'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['th'] = array(
        'class'   => true,
        'style'   => true,
        'colspan' => true,
        'rowspan' => true,
        'scope'   => true,
    );

    $allowed_html['td'] = array(
        'class'   => true,
        'style'   => true,
        'colspan' => true,
        'rowspan' => true,
    );

    /*
     * Images and diagrams.
     */
    $allowed_html['img'] = array(
        'src'      => true,
        'alt'      => true,
        'title'    => true,
        'width'    => true,
        'height'   => true,
        'class'    => true,
        'style'    => true,
        'loading'  => true,
    );

    /*
     * Preserve basic mathematical and formatting elements.
     */
    $allowed_html['sub'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['sup'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['span'] = array(
        'class' => true,
        'style' => true,
    );

    $allowed_html['div'] = array(
        'class' => true,
        'style' => true,
    );

    return $allowed_html;
}


/**
 * Sanitize rich question content.
 */
function bth_cbt_sanitize_question_content( $content ) {

    if ( ! is_string( $content ) ) {
        return '';
    }

    return wp_kses(
        $content,
        bth_cbt_allowed_question_html()
    );
}


/**
 * Determine whether rich content contains readable question text.
 */
function bth_cbt_question_content_has_text( $content ) {

    $text = wp_strip_all_tags(
        (string) $content
    );

    $text = html_entity_decode(
        $text,
        ENT_QUOTES,
        'UTF-8'
    );

    return '' !== trim( $text );
}


/**
 * Import reviewed questions through AJAX.
 */
function bth_cbt_import_reviewed_questions_ajax() {

    /*
     * Permission check.
     */
    if ( ! current_user_can( 'manage_options' ) ) {

        wp_send_json_error(
            array(
                'message' => 'You do not have permission to import questions.',
            ),
            403
        );
    }

    /*
     * Verify nonce.
     */
    check_ajax_referer(
        'bth_cbt_import_reviewed_questions',
        'nonce'
    );

    /*
     * Import session ID.
     */
    $import_id = isset( $_POST['import_id'] )
        ? sanitize_text_field( wp_unslash( $_POST['import_id'] ) )
        : '';

    if ( empty( $import_id ) ) {

        wp_send_json_error(
            array(
                'message' => 'The import session ID is missing.',
            ),
            400
        );
    }

    /*
     * Retrieve import session.
     */
    $import_data = get_transient(
        'bth_cbt_import_' . $import_id
    );

    if (
        ! is_array( $import_data ) ||
        empty( $import_data['user_id'] ) ||
        (int) $import_data['user_id'] !== get_current_user_id()
    ) {

        wp_send_json_error(
            array(
                'message' => 'The import session is invalid or has expired. Please upload the document again.',
            ),
            404
        );
    }

    /*
     * Prevent duplicate imports.
     */
    if (
        get_transient(
            'bth_cbt_import_completed_' . $import_id
        )
    ) {

        wp_send_json_error(
            array(
                'message' => 'These questions have already been imported.',
            ),
            409
        );
    }

    /*
     * Examination is optional. Questions may be imported for General Practice.
     */
    $exam_id = isset( $import_data['exam_id'] )
        ? absint( $import_data['exam_id'] )
        : 0;

    $subject_id = isset( $import_data['subject_id'] )
        ? absint( $import_data['subject_id'] )
        : 0;

    $year = isset( $import_data['year'] )
        ? absint( $import_data['year'] )
        : 0;

    $exam = $exam_id ? get_post( $exam_id ) : null;

    $subject = get_post( $subject_id );

    if ( $exam_id && (
        ! $exam ||
        'bth_examination' !== $exam->post_type ||
        'publish' !== $exam->post_status
    ) ) {

        wp_send_json_error(
            array(
                'message' => 'The selected examination is no longer valid.',
            ),
            400
        );
    }

    if (
        ! $subject ||
        'bth_subject' !== $subject->post_type ||
        'publish' !== $subject->post_status
    ) {

        wp_send_json_error(
            array(
                'message' => 'The selected subject is no longer valid.',
            ),
            400
        );
    }

    /*
     * Subjects belong to the central library and may be used across exams.
     * Do not enforce the legacy single-examination subject meta.
     */

    /*
     * Read submitted questions.
     */
    $questions_json = isset( $_POST['questions'] )
        ? wp_unslash( $_POST['questions'] )
        : '';

    if ( empty( $questions_json ) ) {

        wp_send_json_error(
            array(
                'message' => 'No reviewed questions were submitted.',
            ),
            400
        );
    }

    $questions = json_decode(
        $questions_json,
        true
    );

    if (
        ! is_array( $questions ) ||
        empty( $questions ) ||
        JSON_ERROR_NONE !== json_last_error()
    ) {

        wp_send_json_error(
            array(
                'message' => 'The submitted question data is invalid.',
            ),
            400
        );
    }

    /*
     * Batch limit.
     */
    if ( count( $questions ) > 500 ) {

        wp_send_json_error(
            array(
                'message' => 'A maximum of 500 questions can be imported in one batch.',
            ),
            400
        );
    }

    /*
     * Validate every question before inserting anything.
     */
    $validated_questions = array();

    $errors = array();

    foreach ( $questions as $index => $question ) {

        $question_number = $index + 1;

        if ( ! is_array( $question ) ) {

            $errors[] = 'Question ' . $question_number . ': Invalid question data.';

            continue;
        }

        /*
         * Question content.
         *
         * Rich HTML is supported.
         */
        $question_text = isset( $question['question'] )
            ? bth_cbt_sanitize_question_content(
                $question['question']
            )
            : '';

        /*
         * Options.
         */
        $options = isset( $question['options'] ) && is_array( $question['options'] )
            ? $question['options']
            : array();

        $option_a = isset( $options['A'] )
            ? bth_cbt_sanitize_question_content( $options['A'] )
            : '';

        $option_b = isset( $options['B'] )
            ? bth_cbt_sanitize_question_content( $options['B'] )
            : '';

        $option_c = isset( $options['C'] )
            ? bth_cbt_sanitize_question_content( $options['C'] )
            : '';

        $option_d = isset( $options['D'] )
            ? bth_cbt_sanitize_question_content( $options['D'] )
            : '';

        $option_e = isset( $options['E'] )
            ? bth_cbt_sanitize_question_content( $options['E'] )
            : '';

        /*
         * Correct answer.
         */
        $correct_answer = isset( $question['correct_answer'] )
            ? strtoupper(
                sanitize_text_field(
                    $question['correct_answer']
                )
            )
            : '';

        /*
         * Explanation.
         */
        $explanation = isset( $question['explanation'] )
            ? bth_cbt_sanitize_question_content(
                $question['explanation']
            )
            : '';

        /*
         * Validation.
         */
        $question_errors = array();

        if (
            ! bth_cbt_question_content_has_text(
                $question_text
            )
        ) {

            $question_errors[] = 'question text is missing';
        }

        if (
            ! bth_cbt_question_content_has_text(
                $option_a
            )
        ) {

            $question_errors[] = 'Option A is missing';
        }

        if (
            ! bth_cbt_question_content_has_text(
                $option_b
            )
        ) {

            $question_errors[] = 'Option B is missing';
        }

        if (
            ! bth_cbt_question_content_has_text(
                $option_c
            )
        ) {

            $question_errors[] = 'Option C is missing';
        }

        if (
            ! bth_cbt_question_content_has_text(
                $option_d
            )
        ) {

            $question_errors[] = 'Option D is missing';
        }

        if (
            ! in_array(
                $correct_answer,
                array(
                    'A',
                    'B',
                    'C',
                    'D',
                    'E',
                ),
                true
            )
        ) {

            $question_errors[] = 'a valid correct answer has not been selected';
        }

        /*
         * Option E is optional for A-D answers, but it must contain
         * readable content when E is selected as the correct answer.
         */
        if (
            'E' === $correct_answer &&
            ! bth_cbt_question_content_has_text( $option_e )
        ) {
            $question_errors[] = 'Option E is missing for the selected correct answer';
        }

        /*
         * Reject invalid questions.
         */
        if ( ! empty( $question_errors ) ) {

            $errors[] = 'Question ' . $question_number . ': ' . implode(
                ', ',
                $question_errors
            ) . '.';

            continue;
        }

        /*
         * Store validated question data.
         */
        $validated_questions[] = array(
            'question'       => $question_text,
            'question_html'  => $question_text,
            'option_a'       => $option_a,
            'option_b'       => $option_b,
            'option_c'       => $option_c,
            'option_d'       => $option_d,
            'option_e'       => $option_e,
            'options_html'   => array(
                'A' => $option_a,
                'B' => $option_b,
                'C' => $option_c,
                'D' => $option_d,
                'E' => $option_e,
            ),
            'correct_answer' => $correct_answer,
            'explanation'    => $explanation,
            'number'         => isset( $question['number'] ) ? sanitize_text_field( $question['number'] ) : ( $index + 1 ),
            'answer_source'  => isset( $question['answer_source'] ) ? sanitize_text_field( $question['answer_source'] ) : 'manual_review',
        );
    }

    /*
     * Reject incomplete batches.
     */
    if ( ! empty( $errors ) ) {

        wp_send_json_error(
            array(
                'message' => 'Import blocked. Correct the following issues before trying again: ' . implode( ' ', $errors ),
                'errors'  => $errors,
            ),
            400
        );
    }

    /*
     * Ensure valid questions exist.
     */
    if ( empty( $validated_questions ) ) {

        wp_send_json_error(
            array(
                'message' => 'There are no valid questions to import.',
            ),
            400
        );
    }

    /*
     * Insert validated questions.
     */
    $inserted_ids = array();

    foreach ( $validated_questions as $question ) {

        /*
         * Generate a readable post title.
         */
        $plain_question = wp_strip_all_tags(
            $question['question']
        );

        $post_id = wp_insert_post(
            array(
                'post_type'    => 'bth_question',
                'post_status'  => 'publish',
                'post_title'   => wp_trim_words(
                    $plain_question,
                    12,
                    '...'
                ),
                'post_content' => $question['question'],
            ),
            true
        );

        /*
         * Handle insertion errors.
         */
        if (
            is_wp_error( $post_id ) ||
            ! $post_id
        ) {

            /*
             * Roll back previously inserted questions.
             */
            foreach ( $inserted_ids as $inserted_id ) {

                wp_delete_post(
                    $inserted_id,
                    true
                );
            }

            wp_send_json_error(
                array(
                    'message' => 'A database error occurred while importing. The batch was rolled back. Please try again.',
                ),
                500
            );
        }

        $inserted_ids[] = $post_id;

        /*
         * Optional source examination.
         * General Practice questions have no examination metadata.
         */
        if ( $exam_id ) {
            update_post_meta(
                $post_id,
                '_bth_cbt_exam',
                $exam_id
            );
        } else {
            delete_post_meta(
                $post_id,
                '_bth_cbt_exam'
            );
        }

        /*
         * Subject.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_subject',
            $subject_id
        );

        /*
         * Options.
         *
         * Rich content is preserved.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_option_a',
            $question['option_a']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_option_b',
            $question['option_b']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_option_c',
            $question['option_c']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_option_d',
            $question['option_d']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_option_e',
            $question['option_e']
        );

        /*
         * Rich question and option content for the student renderer.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_question_html',
            $question['question_html']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_options_html',
            $question['options_html']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_content_type',
            'rich_html'
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_original_question_number',
            $question['number']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_answer_source',
            $question['answer_source']
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_source_document',
            sanitize_text_field( $import_data['file_name'] ?? '' )
        );

        /*
         * Correct answer.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_correct_answer',
            $question['correct_answer']
        );

        /*
         * Year.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_year',
            $year
        );

        /*
         * Explanation.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_explanation',
            $question['explanation']
        );

        /*
         * Review status.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_review_status',
            'approved'
        );

        /*
         * Default difficulty.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_difficulty',
            'medium'
        );

        /*
         * Import session.
         */
        update_post_meta(
            $post_id,
            '_bth_cbt_import_id',
            $import_id
        );

        /*
         * Classify only after subject, question text and all five options
         * have been saved. This is free local keyword classification.
         */
        if ( function_exists( 'bth_cbt_classify_question_topic' ) ) {
            bth_cbt_classify_question_topic( $post_id );
        }
    }

    /*
     * Mark import session completed.
     */
    set_transient(
        'bth_cbt_import_completed_' . $import_id,
        true,
        DAY_IN_SECONDS
    );

    /*
     * Successful response.
     */
    wp_send_json_success(
        array(
            'message'  => 'Questions imported and approved successfully.',
            'imported' => count( $inserted_ids ),
        )
    );
}


/*
 * Register AJAX endpoint.
 */
add_action(
    'wp_ajax_bth_cbt_import_reviewed_questions',
    'bth_cbt_import_reviewed_questions_ajax'
);
