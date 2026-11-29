<?php

if (! defined('ABSPATH')) {
    exit;
}


/**
 * ==========================================
 * STUDENT EXAMINATION SESSION
 * ==========================================
 */


/**
 * Get current student's examination session.
 */
function bth_cbt_get_student_exam_session()
{

    if (! is_user_logged_in()) {
        return false;
    }

    return get_transient(
        'bth_cbt_student_exam_' . get_current_user_id()
    );
}


/**
 * Save student examination session.
 */
function bth_cbt_save_student_exam_session($session)
{

    if (! is_user_logged_in()) {
        return false;
    }

    // Keep the session available beyond its exam deadline so the next
    // request can safely finalize the result from the last saved answers.
    $remaining_time = isset($session['expires_at'])
        ? max(0, absint($session['expires_at']) - time())
        : HOUR_IN_SECONDS;

    $session_ttl = max(
        DAY_IN_SECONDS,
        $remaining_time + DAY_IN_SECONDS
    );

    return set_transient(
        'bth_cbt_student_exam_' . get_current_user_id(),
        $session,
        $session_ttl
    );
}


/**
 * Clear student examination session.
 */
function bth_cbt_clear_student_exam_session()
{

    if (! is_user_logged_in()) {
        return;
    }

    delete_transient(
        'bth_cbt_student_exam_' . get_current_user_id()
    );
}


/**
 * Clear student examination result.
 */
function bth_cbt_clear_student_exam_result()
{

    if (! is_user_logged_in()) {
        return;
    }

    delete_transient(
        'bth_cbt_student_exam_result_' . get_current_user_id()
    );
}


/**
 * Finalize an examination whose time has expired.
 * Only answers already saved in the session are scored after expiry.
 */
function bth_cbt_finalize_expired_student_exam($session)
{

    if (
        ! is_array($session) ||
        empty($session['question_ids']) ||
        'in_progress' !== ($session['status'] ?? '') ||
        empty($session['expires_at']) ||
        time() < absint($session['expires_at'])
    ) {
        return false;
    }

    $result = bth_cbt_calculate_student_exam_result($session);

    if ($result) {
        bth_cbt_save_student_exam_result($result);
    }

    bth_cbt_clear_student_exam_session();

    return $result;
}


/**
 * Get examination categories.
 */
function bth_cbt_get_student_exam_categories()
{
    $terms = get_terms(array('taxonomy' => 'bth_exam_category', 'hide_empty' => false));
    return is_wp_error($terms) ? array() : $terms;
}

/**
 * Get central-library subjects, optionally filtered by category.
 * Category 0 means General Practice (subjects without an exam category).
 */
function bth_cbt_get_student_subjects($category_id = 0)
{
    $category_id = absint($category_id);

    $args = array(
        'post_type'              => 'bth_subject',
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'orderby'                => 'title',
        'order'                  => 'ASC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    );

    if ($category_id) {
        $args['tax_query'] = array(
            array(
                'taxonomy' => 'bth_exam_category',
                'field'    => 'term_id',
                'terms'    => $category_id,
            ),
        );
    } else {
        // General Practice contains subjects not assigned to an examination category.
        $args['tax_query'] = array(
            array(
                'taxonomy' => 'bth_exam_category',
                'operator' => 'NOT EXISTS',
            ),
        );
    }

    return get_posts($args);
}

/**
 * Get approved questions for a central-library subject.
 * General Practice excludes questions tagged with a source examination.
 */
function bth_cbt_get_exam_questions($category_id, $subject_id, $question_count = 20)
{
    $category_id = absint($category_id);
    $subject_id = absint($subject_id);
    $question_count = absint($question_count);

    if (!$subject_id || !$question_count) {
        return array();
    }

    $meta_query = array(
        array(
            'key'     => '_bth_cbt_subject',
            'value'   => $subject_id,
            'compare' => '=',
        ),
        array(
            'key'     => '_bth_cbt_review_status',
            'value'   => 'approved',
            'compare' => '=',
        ),
    );

    if (!$category_id) {
        // General Practice excludes questions tagged with a source examination.
        $meta_query[] = array(
            'relation' => 'OR',
            array(
                'key'     => '_bth_cbt_exam',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_bth_cbt_exam',
                'value'   => '',
                'compare' => '=',
            ),
            array(
                'key'     => '_bth_cbt_exam',
                'value'   => '0',
                'compare' => '=',
            ),
        );
    }

    /*
     * Fetch only the required number of approved question posts.
     * Random selection happens in the database, avoiding the previous
     * approach of loading every matching question ID into PHP memory.
     * The returned posts are already randomized and have their metadata
     * cache primed for the examination rendering stage.
     */
    return get_posts(array(
        'post_type'              => 'bth_question',
        'post_status'            => 'publish',
        'posts_per_page'         => $question_count,
        'orderby'                => 'rand',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
        'cache_results'          => true,
        'meta_query'             => $meta_query,
    ));
}

/** Start a multi-subject student practice session. */
function bth_cbt_start_student_exam($category_id, $subject_ids, $questions_per_subject = 20)
{
    $category_id = absint($category_id);
    $subject_ids = array_values(array_unique(array_filter(array_map('absint', (array) $subject_ids))));
    $questions_per_subject = absint($questions_per_subject);

    // Never replace a student's examination that is still in progress.
    // This also protects against a stale selection form submitted from another tab.
    $existing_session = bth_cbt_get_student_exam_session();
    if (
        is_array($existing_session) &&
        'in_progress' === ($existing_session['status'] ?? '')
    ) {
        $existing_expiry = isset($existing_session['expires_at'])
            ? absint($existing_session['expires_at'])
            : 0;

        if (! $existing_expiry || time() < $existing_expiry) {
            return false;
        }

        // An expired session must be finalized before a replacement can begin.
        bth_cbt_finalize_expired_student_exam($existing_session);
        bth_cbt_clear_student_exam_session();
    }

    if (empty($subject_ids) || count($subject_ids) > 4 || ! in_array($questions_per_subject, array(5, 10, 15, 20, 30, 40), true)) {
        return false;
    }
    $category = $category_id ? get_term($category_id, 'bth_exam_category') : null;
    if ($category_id && (! $category || is_wp_error($category))) {
        return false;
    }
    $eligible_subjects = bth_cbt_get_student_subjects($category_id);
    $eligible_ids = array_map('absint', wp_list_pluck($eligible_subjects, 'ID'));
    foreach ($subject_ids as $subject_id) {
        if (! in_array($subject_id, $eligible_ids, true)) {
            return false;
        }
    }
    $question_ids = array();
    $question_subjects = array();
    $subject_question_counts = array();
    $subject_names = array();
    foreach ($subject_ids as $subject_id) {
        $subject = get_post($subject_id);
        $questions = bth_cbt_get_exam_questions($category_id, $subject_id, $questions_per_subject);
        if (empty($questions) || count($questions) < $questions_per_subject) {
            return false;
        }
        $subject_names[$subject_id] = $subject->post_title;
        $subject_question_counts[$subject_id] = count($questions);
        foreach ($questions as $question) {
            $qid = absint($question->ID);
            $question_ids[] = $qid;
            $question_subjects[$qid] = $subject_id;
        }
    }
    if (empty($question_ids)) {
        return false;
    }
    // Questions are already randomized independently inside each subject.
    // Preserve the selected subject sequence so subject blocks never mix.
    $total_questions = count($question_ids);
    $duration = max(10 * MINUTE_IN_SECONDS, $total_questions * MINUTE_IN_SECONDS);
    $session = array(
        'exam_id' => 0,
        'category_id' => $category_id,
        'category_name' => $category ? $category->name : 'General Practice',
        'practice_mode' => $category_id ? 'exam_category' : 'general',
        'subject_ids' => $subject_ids,
        'subject_names' => $subject_names,
        'subject_question_counts' => $subject_question_counts,
        'questions_per_subject' => $questions_per_subject,
        'question_ids' => $question_ids,
        'question_subjects' => $question_subjects,
        'answers' => array(),
        'started_at' => time(),
        'expires_at' => time() + $duration,
        'status' => 'in_progress',
    );
    bth_cbt_save_student_exam_session($session);
    bth_cbt_clear_student_exam_result();
    return $session;
}


/**
 * ==========================================
 * AUTOMATIC ANSWER SAVING
 * ==========================================
 */


/**
 * Save an individual answer through AJAX.
 */
function bth_cbt_ajax_save_student_answer()
{

    check_ajax_referer(
        'bth_cbt_save_answers',
        'nonce'
    );

    if (! is_user_logged_in()) {

        wp_send_json_error(
            array(
                'message' => 'You must be logged in.',
            ),
            403
        );
    }

    /*
     * Verify subscription access.
     */
    if (
        ! function_exists(
            'bth_cbt_current_user_can_access_platform'
        ) ||
        ! bth_cbt_current_user_can_access_platform()
    ) {

        wp_send_json_error(
            array(
                'message' => 'Subscription access required.',
            ),
            403
        );
    }

    /*
     * Get active examination session.
     */
    $session = bth_cbt_get_student_exam_session();

    if (
        ! $session ||
        'in_progress' !== $session['status']
    ) {

        wp_send_json_error(
            array(
                'message' => 'No active examination.',
            ),
            400
        );
    }

    /*
     * Check examination expiry.
     */
    if (
        isset($session['expires_at']) &&
        time() >= absint($session['expires_at'])
    ) {

        // Finalize on the server as soon as an expired-session request arrives.
        // This is a fallback if the browser timer was delayed or throttled.
        bth_cbt_finalize_expired_student_exam($session);

        wp_send_json_error(
            array(
                'message'      => 'Examination time has expired. Your saved answers have been submitted.',
                'exam_expired' => true,
            ),
            400
        );
    }

    /*
     * Get submitted answer.
     */
    $question_id = isset($_POST['question_id'])
        ? absint($_POST['question_id'])
        : 0;

    $answer = isset($_POST['answer'])
        ? strtoupper(
            sanitize_text_field(
                wp_unslash($_POST['answer'])
            )
        )
        : '';

    /*
     * Validate submitted answer.
     */
    if (
        ! $question_id ||
        ! in_array(
            $answer,
            array('A', 'B', 'C', 'D', 'E'),
            true
        )
    ) {

        wp_send_json_error(
            array(
                'message' => 'Invalid answer.',
            ),
            400
        );
    }

    /*
     * Confirm question belongs
     * to the current examination.
     */
    if (
        ! in_array(
            $question_id,
            array_map(
                'absint',
                $session['question_ids']
            ),
            true
        )
    ) {

        wp_send_json_error(
            array(
                'message' => 'Invalid examination question.',
            ),
            403
        );
    }

    /*
     * Save answer.
     */
    if (! isset($session['answers'])) {
        $session['answers'] = array();
    }

    $session['answers'][$question_id] = $answer;

    bth_cbt_save_student_exam_session($session);

    wp_send_json_success(
        array(
            'message'     => 'Answer saved successfully.',
            'question_id' => $question_id,
        )
    );
}

add_action(
    'wp_ajax_bth_cbt_save_student_answer',
    'bth_cbt_ajax_save_student_answer'
);


/**
 * ==========================================
 * EXAMINATION RESULTS
 * ==========================================
 */


/**
 * Retrieve sanitized rich question and option content.
 * Falls back to existing plain-text metadata for legacy questions.
 */
function bth_cbt_get_question_rich_content($question_id)
{
    $question_id = absint($question_id);
    $question = get_post($question_id);
    $question_html = get_post_meta($question_id, '_bth_cbt_question_html', true);
    if (! is_string($question_html) || '' === trim($question_html)) {
        $question_html = $question ? $question->post_content : '';
    }

    $options_html = get_post_meta($question_id, '_bth_cbt_options_html', true);
    if (! is_array($options_html)) {
        $options_html = array();
    }

    $options = array();
    foreach (array('A', 'B', 'C', 'D', 'E') as $letter) {
        $plain = get_post_meta($question_id, '_bth_cbt_option_' . strtolower($letter), true);
        $rich = isset($options_html[$letter]) && is_string($options_html[$letter])
            ? $options_html[$letter]
            : '';
        $options[$letter] = '' !== trim($rich) ? $rich : esc_html($plain);
    }

    return array(
        'question_html' => wp_kses_post($question_html),
        'options_html'  => array_map('wp_kses_post', $options),
    );
}


/**
 * Calculate examination result.
 */
function bth_cbt_calculate_student_exam_result(
    $session
) {

    if (empty($session['question_ids']) || ! is_array($session['question_ids'])) {
        return false;
    }

    $question_ids = array_values(array_unique(array_filter(array_map('absint', $session['question_ids']))));
    $answers = isset($session['answers']) && is_array($session['answers'])
        ? $session['answers']
        : array();

    $total_questions = 0;
    $marked_questions = 0;
    $unmarked_questions = 0;
    $unavailable_questions = 0;
    $correct = 0;
    $wrong = 0;
    $unanswered = 0;
    $attempted_unmarked = 0;
    $unanswered_unmarked = 0;

    $review = array();
    $subject_stats = array();
    $question_subjects = isset($session['question_subjects']) && is_array($session['question_subjects'])
        ? $session['question_subjects']
        : array();

    // Prime post and metadata caches before scoring the completed session.
    if (! empty($question_ids)) {
        $result_posts = get_posts(
            array(
                'post_type'      => 'bth_question',
                'post_status'    => 'any',
                'posts_per_page' => count($question_ids),
                'post__in'       => $question_ids,
                'orderby'        => 'post__in',
            )
        );

        if (! empty($result_posts)) {
            update_post_cache($result_posts);
            update_meta_cache('post', $question_ids);
        }
    }

    foreach ($question_ids as $question_id) {

        $subject_id = isset($question_subjects[$question_id]) ? absint($question_subjects[$question_id]) : 0;
        if (! isset($subject_stats[$subject_id])) {
            $subject_stats[$subject_id] = array(
                'subject_id'          => $subject_id,
                'total'               => 0,
                'marked'              => 0,
                'unmarked'            => 0,
                'unavailable'         => 0,
                'correct'             => 0,
                'wrong'               => 0,
                'unanswered'          => 0,
                'attempted_unmarked'  => 0,
                'unanswered_unmarked' => 0,
            );
        }

        // Every question selected for the session remains represented in the
        // result, even if an administrator removed it while the exam was active.
        $total_questions++;
        $subject_stats[$subject_id]['total']++;

        $question = get_post($question_id);
        if (! $question || 'bth_question' !== $question->post_type) {
            $unavailable_questions++;
            $subject_stats[$subject_id]['unavailable']++;
            $review[] = array(
                'question_id'      => $question_id,
                'subject_id'       => $subject_id,
                'subject_name'     => isset($session['subject_names'][$subject_id]) ? $session['subject_names'][$subject_id] : '',
                'question'         => '<p>This question is no longer available.</p>',
                'options'          => array(),
                'options_html'     => array(),
                'student_answer'   => '',
                'correct_answer'   => '',
                'answer_available' => false,
                'explanation'      => '',
                'status'           => 'unavailable',
            );
            continue;
        }

        $student_answer = isset($answers[$question_id])
            ? strtoupper(sanitize_text_field($answers[$question_id]))
            : '';

        // Only valid A-E answer keys are markable. Missing/invalid keys must
        // not cause a student's selected answer to be counted as incorrect.
        $correct_answer = strtoupper(
            trim(
                (string) get_post_meta($question_id, '_bth_cbt_correct_answer', true)
            )
        );
        if (! in_array($correct_answer, array('A', 'B', 'C', 'D', 'E'), true)) {
            $correct_answer = '';
        }

        $options = array(
            'A' => get_post_meta($question_id, '_bth_cbt_option_a', true),
            'B' => get_post_meta($question_id, '_bth_cbt_option_b', true),
            'C' => get_post_meta($question_id, '_bth_cbt_option_c', true),
            'D' => get_post_meta($question_id, '_bth_cbt_option_d', true),
            'E' => get_post_meta($question_id, '_bth_cbt_option_e', true),
        );

        if (! in_array($student_answer, array('A', 'B', 'C', 'D', 'E'), true)) {
            $student_answer = '';
        }

        if ('' === $correct_answer) {
            $unmarked_questions++;
            $subject_stats[$subject_id]['unmarked']++;

            if ('' !== $student_answer) {
                $attempted_unmarked++;
                $subject_stats[$subject_id]['attempted_unmarked']++;
            } else {
                $unanswered_unmarked++;
                $subject_stats[$subject_id]['unanswered_unmarked']++;
            }

            $status = 'unmarked';
        } else {
            $marked_questions++;
            $subject_stats[$subject_id]['marked']++;

            if ('' === $student_answer) {
                $unanswered++;
                $subject_stats[$subject_id]['unanswered']++;
                $status = 'unanswered';
            } elseif ($student_answer === $correct_answer) {
                $correct++;
                $subject_stats[$subject_id]['correct']++;
                $status = 'correct';
            } else {
                $wrong++;
                $subject_stats[$subject_id]['wrong']++;
                $status = 'wrong';
            }
        }

        $rich_content = bth_cbt_get_question_rich_content($question_id);

        $review[] = array(
            'question_id'          => $question_id,
            'subject_id'           => $subject_id,
            'subject_name'         => isset($session['subject_names'][$subject_id]) ? $session['subject_names'][$subject_id] : '',
            'question'             => $rich_content['question_html'],
            'options'              => $options,
            'options_html'         => $rich_content['options_html'],
            'student_answer'       => $student_answer,
            'correct_answer'       => $correct_answer,
            'answer_available'     => '' !== $correct_answer,
            'explanation'          => get_post_meta($question_id, '_bth_cbt_explanation', true),
            'status'               => $status,
        );
    }

    $percentage = $marked_questions > 0
        ? round(($correct / $marked_questions) * 100, 2)
        : 0;

    foreach ($subject_stats as $subject_id => $stats) {
        $subject_stats[$subject_id]['percentage'] = $stats['marked']
            ? round(($stats['correct'] / $stats['marked']) * 100, 2)
            : 0;
        $subject_stats[$subject_id]['subject_name'] = isset($session['subject_names'][$subject_id])
            ? $session['subject_names'][$subject_id]
            : '';
    }

    return array(
        'exam_id'               => 0,
        'category_id'           => isset($session['category_id']) ? absint($session['category_id']) : 0,
        'category_name'         => isset($session['category_name']) ? $session['category_name'] : 'General Practice',
        'subject_ids'           => isset($session['subject_ids']) ? $session['subject_ids'] : array(),
        'subject_stats'         => $subject_stats,
        'total_questions'       => $total_questions,
        'marked_questions'      => $marked_questions,
        'unmarked_questions'    => $unmarked_questions,
        'unavailable_questions' => $unavailable_questions,
        'correct'               => $correct,
        'wrong'                 => $wrong,
        'unanswered'            => $unanswered,
        'attempted_unmarked'    => $attempted_unmarked,
        'unanswered_unmarked'   => $unanswered_unmarked,
        'percentage'            => $percentage,
        'review'                => $review,
        'completed_at'          => time(),
    );
}

/**
 * Save student examination result.
 */
function bth_cbt_save_student_exam_result($result)
{

    if (! is_user_logged_in()) {
        return false;
    }

    return set_transient(
        'bth_cbt_student_exam_result_' . get_current_user_id(),
        $result,
        DAY_IN_SECONDS
    );
}


/**
 * Get student examination result.
 */
function bth_cbt_get_student_exam_result()
{

    if (! is_user_logged_in()) {
        return false;
    }

    return get_transient(
        'bth_cbt_student_exam_result_' . get_current_user_id()
    );
}


/**
 * Render examination result.
 */
function bth_cbt_render_student_exam_result($result)
{

    if (empty($result)) {
        return '';
    }

    $category_name = isset($result['category_name']) ? $result['category_name'] : 'General Practice';

    $subject_names = array();
    if (! empty($result['subject_stats'])) {
        foreach ($result['subject_stats'] as $stats) {
            if (! empty($stats['subject_name'])) {
                $subject_names[] = $stats['subject_name'];
            }
        }
    }

    ob_start();

?>

    <div class="bth-cbt-results">

        <div class="bth-cbt-results-header">

            <h2>Examination Completed</h2>

            <p>
                <?php
                echo esc_html($category_name);
                ?>
            </p>

            <p>
                <?php
                echo esc_html(
                    implode(', ', $subject_names)
                );
                ?>
            </p>

        </div>


        <div class="bth-cbt-score-card">

            <div class="bth-cbt-score-circle">

                <span>
                    <?php
                    echo esc_html(
                        $result['percentage']
                    );
                    ?>%
                </span>

            </div>

            <h3>Your Score</h3>

            <p>
                <?php
                echo esc_html(
                    $result['correct']
                );
                ?>

                out of

                <?php
                echo esc_html(
                    isset($result['marked_questions']) ? $result['marked_questions'] : $result['total_questions']
                );
                ?>

                marked questions
            </p>

        </div>


        <div class="bth-cbt-result-summary">

            <div class="bth-cbt-summary-box correct">

                <span class="bth-cbt-summary-number">
                    <?php
                    echo esc_html(
                        $result['correct']
                    );
                    ?>
                </span>

                <span>Correct</span>

            </div>


            <div class="bth-cbt-summary-box wrong">

                <span class="bth-cbt-summary-number">
                    <?php
                    echo esc_html(
                        $result['wrong']
                    );
                    ?>
                </span>

                <span>Wrong</span>

            </div>


            <div class="bth-cbt-summary-box unanswered">

                <span class="bth-cbt-summary-number">
                    <?php
                    echo esc_html(
                        $result['unanswered']
                    );
                    ?>
                </span>

                <span>Unanswered</span>

            </div>

            <div class="bth-cbt-summary-box unmarked">

                <span class="bth-cbt-summary-number">
                    <?php echo esc_html(isset($result['attempted_unmarked']) ? $result['attempted_unmarked'] : 0); ?>
                </span>

                <span>Attempted, not marked</span>

            </div>

            <div class="bth-cbt-summary-box unmarked">

                <span class="bth-cbt-summary-number">
                    <?php echo esc_html(isset($result['unanswered_unmarked']) ? $result['unanswered_unmarked'] : 0); ?>
                </span>

                <span>No key, not answered</span>

            </div>

            <?php if (! empty($result['unavailable_questions'])) : ?>
                <div class="bth-cbt-summary-box unmarked">
                    <span class="bth-cbt-summary-number"><?php echo esc_html($result['unavailable_questions']); ?></span>
                    <span>Unavailable questions</span>
                </div>
            <?php endif; ?>

        </div>


        <?php if (! empty($result['subject_stats'])) : ?>
            <div class="bth-cbt-result-summary bth-cbt-subject-results">
                <?php foreach ($result['subject_stats'] as $subject_stats) : ?>
                    <div class="bth-cbt-summary-box">
                        <strong><?php echo esc_html($subject_stats['subject_name']); ?></strong>
                        <span><?php echo esc_html($subject_stats['correct'] . ' / ' . (isset($subject_stats['marked']) ? $subject_stats['marked'] : $subject_stats['total']) . ' marked'); ?></span>
                        <span><?php echo esc_html($subject_stats['percentage']); ?>%</span>
                        <?php if (! empty($subject_stats['unavailable'])) : ?>
                            <small><?php echo esc_html($subject_stats['unavailable']); ?> unavailable</small>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="bth-cbt-review">

            <h3>Review Your Answers</h3>


            <?php foreach (
                $result['review'] as $index => $item
            ) : ?>

                <div class="bth-cbt-review-question">

                    <div class="bth-cbt-review-heading">

                        <strong>
                            <?php if (! empty($item['subject_name'])) : ?>
                                <span class="bth-cbt-review-subject"><?php echo esc_html($item['subject_name']); ?></span>
                            <?php endif; ?>
                            Question
                            <?php
                            echo esc_html(
                                $index + 1
                            );
                            ?>
                        </strong>

                        <span class="bth-cbt-review-status <?php
                                                            echo esc_attr(
                                                                $item['status']
                                                            );
                                                            ?>">

                            <?php
                            if ('correct' === $item['status']) {

                                echo 'Correct';
                            } elseif ('wrong' === $item['status']) {

                                echo 'Incorrect';
                            } elseif ('unmarked' === $item['status']) {

                                echo 'Not marked';
                            } elseif ('unavailable' === $item['status']) {

                                echo 'Unavailable';
                            } else {

                                echo 'Unanswered';
                            }
                            ?>

                        </span>

                    </div>


                    <div class="bth-cbt-review-question-text">

                        <?php
                        echo wp_kses_post(
                            $item['question']
                        );
                        ?>

                    </div>


                    <div class="bth-cbt-review-options">

                        <?php foreach (
                            $item['options'] as $letter => $option
                        ) : ?>

                            <?php

                            $option_class = '';

                            if (
                                ! empty($item['answer_available']) &&
                                $letter === $item['correct_answer']
                            ) {

                                $option_class = ' correct-option';
                            } elseif (
                                'unmarked' === $item['status'] &&
                                $letter === $item['student_answer']
                            ) {

                                // Show the student's selection without implying it is wrong.
                                $option_class = ' selected-unmarked-option';
                            } elseif (
                                $letter === $item['student_answer']
                            ) {

                                $option_class = ' wrong-option';
                            }

                            ?>

                            <div class="bth-cbt-review-option<?php
                                                                echo esc_attr(
                                                                    $option_class
                                                                );
                                                                ?>">

                                <strong>
                                    <?php
                                    echo esc_html(
                                        $letter
                                    );
                                    ?>.
                                </strong>

                                <?php
                                echo wp_kses_post(
                                    isset($item['options_html'][$letter]) && '' !== trim($item['options_html'][$letter])
                                        ? $item['options_html'][$letter]
                                        : esc_html($option)
                                );
                                ?>

                            </div>

                        <?php endforeach; ?>

                    </div>


                    <div class="bth-cbt-answer-information">

                        <p>

                            <strong>Your Answer:</strong>

                            <?php

                            if (
                                ! empty($item['student_answer'])
                            ) {

                                echo esc_html(
                                    $item['student_answer']
                                );

                                if (isset($item['options'][$item['student_answer']])) {
                                    echo ' - ' . esc_html(wp_strip_all_tags($item['options'][$item['student_answer']]));
                                }
                            } else {

                                echo 'Not answered';
                            }

                            ?>

                        </p>


                        <p>

                            <strong>Correct Answer:</strong>

                            <?php if (! empty($item['answer_available'])) : ?>
                                <?php echo esc_html($item['correct_answer']); ?>
                                <?php if (isset($item['options'][$item['correct_answer']])) : ?>
                                    - <?php echo esc_html(wp_strip_all_tags($item['options'][$item['correct_answer']])); ?>
                                <?php endif; ?>
                            <?php else : ?>
                                <strong>Answer not available</strong>
                            <?php endif; ?>

                        </p>

                    </div>


                    <?php if (
                        ! empty($item['explanation'])
                    ) : ?>

                        <div class="bth-cbt-explanation">

                            <strong>Explanation:</strong>

                            <div class="bth-cbt-explanation-content">
                                <?php
                                echo wp_kses_post(
                                    $item['explanation']
                                );
                                ?>
                            </div>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>


        <div class="bth-cbt-result-footer">

            <form method="post">

                <?php
                wp_nonce_field(
                    'bth_cbt_start_exam',
                    'bth_cbt_start_exam_nonce'
                );
                ?>

                <input
                    type="hidden"
                    name="bth_cbt_student_action"
                    value="new_exam">

                <button
                    type="submit"
                    class="bth-cbt-start-button">
                    Take Another Examination
                </button>

            </form>

        </div>

    </div>

    <?php

    return ob_get_clean();
}


/**
 * ==========================================
 * STUDENT EXAMINATION SHORTCODE
 * ==========================================
 */


/**
 * Examination shortcode.
 *
 * Shortcode:
 * [bth_cbt_examination]
 */
function bth_cbt_student_examination_shortcode()
{

    ob_start();

    $message = '';

    /*
     * Require login.
     */
    if (! is_user_logged_in()) {

    ?>

        <div class="bth-cbt-message">

            <h3>Login Required</h3>

            <p>
                Please log in to access the examination platform.
            </p>

        </div>

    <?php

        return ob_get_clean();
    }


    /*
     * Require active subscription.
     */
    if (
        ! function_exists(
            'bth_cbt_current_user_can_access_platform'
        ) ||
        ! bth_cbt_current_user_can_access_platform()
    ) {

    ?>

        <div class="bth-cbt-message">

            <h3>Subscription Required</h3>

            <p>
                You need an active subscription
                to access the examination platform.
            </p>

        </div>

    <?php

        return ob_get_clean();
    }


    /*
     * Handle starting a new examination.
     */
    if (
        isset($_POST['bth_cbt_student_action']) &&
        'new_exam' === sanitize_text_field(
            wp_unslash(
                $_POST['bth_cbt_student_action']
            )
        )
    ) {

        if (
            isset($_POST['bth_cbt_start_exam_nonce']) &&
            wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['bth_cbt_start_exam_nonce']
                    )
                ),
                'bth_cbt_start_exam'
            )
        ) {

            bth_cbt_clear_student_exam_session();

            bth_cbt_clear_student_exam_result();
        }
    }


    /*
     * Save answers through normal form.
     */
    if (
        isset($_POST['bth_cbt_student_action']) &&
        'save_answers' === sanitize_text_field(
            wp_unslash(
                $_POST['bth_cbt_student_action']
            )
        )
    ) {

        if (
            isset($_POST['bth_cbt_answers_nonce']) &&
            wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['bth_cbt_answers_nonce']
                    )
                ),
                'bth_cbt_save_answers'
            )
        ) {

            $session =
                bth_cbt_get_student_exam_session();

            if (
                $session &&
                'in_progress' === $session['status'] &&
                (empty($session['expires_at']) || time() < absint($session['expires_at']))
            ) {

                $posted_answers = isset($_POST['bth_cbt_answers']) && is_array($_POST['bth_cbt_answers'])
                    ? wp_unslash($_POST['bth_cbt_answers'])
                    : array();

                $clean_answers = array();

                foreach (
                    $session['question_ids']
                    as $question_id
                ) {

                    $question_id = absint(
                        $question_id
                    );

                    if (
                        isset(
                            $posted_answers[$question_id]
                        )
                    ) {

                        $answer = strtoupper(
                            sanitize_text_field(
                                $posted_answers[$question_id]
                            )
                        );

                        if (
                            in_array(
                                $answer,
                                array('A', 'B', 'C', 'D', 'E'),
                                true
                            )
                        ) {

                            $clean_answers[$question_id] = $answer;
                        }
                    }
                }

                // Merge submitted answers with earlier AJAX autosaves. A partial form
                // submission must not erase answers already saved in the session.
                $existing_answers = isset($session['answers']) && is_array($session['answers'])
                    ? $session['answers']
                    : array();

                $session['answers'] = array_merge(
                    $existing_answers,
                    $clean_answers
                );

                bth_cbt_save_student_exam_session(
                    $session
                );

                $message = '
                    <div class="bth-cbt-success-message">
                        Your answers have been saved successfully.
                    </div>
                ';
            }
        }
    }


    /*
     * Submit examination.
     */
    if (
        isset($_POST['bth_cbt_student_action']) &&
        'submit_exam' === sanitize_text_field(
            wp_unslash(
                $_POST['bth_cbt_student_action']
            )
        )
    ) {

        if (
            isset($_POST['bth_cbt_answers_nonce']) &&
            wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['bth_cbt_answers_nonce']
                    )
                ),
                'bth_cbt_save_answers'
            )
        ) {

            $session =
                bth_cbt_get_student_exam_session();

            if (
                $session &&
                'in_progress' === $session['status']
            ) {

                if (! empty($session['expires_at']) && time() >= absint($session['expires_at'])) {

                    // The deadline has passed. Ignore late form data and score
                    // only the answers already saved before expiry.
                    bth_cbt_finalize_expired_student_exam($session);
                } else {

                    $posted_answers = isset($_POST['bth_cbt_answers']) && is_array($_POST['bth_cbt_answers'])
                        ? wp_unslash($_POST['bth_cbt_answers'])
                        : array();

                    $clean_answers = array();

                    foreach (
                        $session['question_ids']
                        as $question_id
                    ) {

                        $question_id = absint(
                            $question_id
                        );

                        if (
                            isset(
                                $posted_answers[$question_id]
                            )
                        ) {

                            $answer = strtoupper(
                                sanitize_text_field(
                                    $posted_answers[$question_id]
                                )
                            );

                            if (
                                in_array(
                                    $answer,
                                    array('A', 'B', 'C', 'D', 'E'),
                                    true
                                )
                            ) {

                                $clean_answers[$question_id] = $answer;
                            }
                        }
                    }

                    // Merge submitted answers with earlier AJAX autosaves. A partial form
                    // submission must not erase answers already saved in the session.
                    $existing_answers = isset($session['answers']) && is_array($session['answers'])
                        ? $session['answers']
                        : array();

                    $session['answers'] = array_merge(
                        $existing_answers,
                        $clean_answers
                    );

                    bth_cbt_save_student_exam_session(
                        $session
                    );

                    $result =
                        bth_cbt_calculate_student_exam_result(
                            $session
                        );

                    if ($result) {

                        bth_cbt_save_student_exam_result(
                            $result
                        );

                        bth_cbt_clear_student_exam_session();
                    }
                } // End unexpired submission branch.

            }
        }
    }


    /*
     * Get current examination session.
     */
    $session =
        bth_cbt_get_student_exam_session();

    // Remove older single-subject sessions that predate this combined-subject format.
    if ($session && empty($session['subject_ids'])) {
        bth_cbt_clear_student_exam_session();
        $session = false;
    }

    /*
     * Clear expired session.
     */
    if (
        $session &&
        isset($session['expires_at']) &&
        time() >= absint($session['expires_at'])
    ) {

        bth_cbt_finalize_expired_student_exam($session);

        $session = false;
    }


    /*
     * Display result if no active session.
     */
    if (! $session) {

        $result =
            bth_cbt_get_student_exam_result();

        if ($result) {

            echo $message;

            echo bth_cbt_render_student_exam_result(
                $result
            );

            return ob_get_clean();
        }
    }


    /*
     * ======================================
     * ACTIVE EXAMINATION
     * ======================================
     */

    if ($session) {

        $exam_title = isset($session['category_name']) ? $session['category_name'] : 'General Practice';

        $active_subject_names = isset($session['subject_names']) ? array_values($session['subject_names']) : array();

        $question_ids = $session['question_ids'];

        $answers = isset($session['answers'])
            ? $session['answers']
            : array();

        $remaining_time = max(
            0,
            $session['expires_at'] - time()
        );

    ?>

        <div class="bth-cbt-active-exam">

            <?php echo $message; ?>


            <div class="bth-cbt-exam-header">

                <div class="bth-cbt-exam-title">

                    <h2>
                        <?php
                        echo esc_html($exam_title);
                        ?>
                    </h2>

                    <p><?php echo esc_html(implode(' · ', $active_subject_names)); ?></p>

                </div>


                <div class="bth-cbt-exam-timer">

                    <span>Time Remaining</span>

                    <strong
                        id="bth-cbt-exam-timer"
                        data-time="<?php
                                    echo esc_attr(
                                        $remaining_time
                                    );
                                    ?>"
                        data-expires-at="<?php
                                            echo esc_attr(
                                                absint($session['expires_at'])
                                            );
                                            ?>">
                        30:00
                    </strong>

                </div>

            </div>


            <form
                method="post"
                id="bth-cbt-exam-form"
                class="bth-cbt-exam-form">

                <?php
                wp_nonce_field(
                    'bth_cbt_save_answers',
                    'bth_cbt_answers_nonce'
                );
                ?>


                <div class="bth-cbt-question-navigation">

                    <h3>Question Navigation</h3>

                    <div class="bth-cbt-question-nav-grid">

                        <?php foreach (
                            $question_ids
                            as $index => $question_id
                        ) : ?>

                            <a
                                href="#bth-cbt-question-<?php
                                                        echo esc_attr(
                                                            $index + 1
                                                        );
                                                        ?>"
                                class="bth-cbt-question-nav-item<?php
                                                                echo isset(
                                                                    $answers[$question_id]
                                                                )
                                                                    ? ' answered'
                                                                    : '';
                                                                ?>"
                                data-question-number="<?php
                                                        echo esc_attr(
                                                            $index + 1
                                                        );
                                                        ?>">

                                <?php
                                echo esc_html(
                                    $index + 1
                                );
                                ?>

                            </a>

                        <?php endforeach; ?>

                    </div>

                </div>


                <div class="bth-cbt-question-pager" id="bth-cbt-question-pager-top">
                    <button type="button" class="bth-cbt-page-button" data-page-action="previous" disabled>← Previous</button>
                    <span class="bth-cbt-page-indicator" aria-live="polite">Page 1</span>
                    <label class="bth-cbt-page-size-label">Questions per page
                        <select class="bth-cbt-page-size">
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5" selected>5</option>
                        </select>
                    </label>
                    <button type="button" class="bth-cbt-page-button" data-page-action="next">Next →</button>
                </div>

                <div class="bth-cbt-question-list">

                    <?php $bth_previous_subject_id = null; ?>
                    <?php $bth_subject_group_open = false; ?>
                    <?php $bth_rendered_question_index = 0; ?>
                    <?php foreach (
                        $question_ids
                        as $index => $question_id
                    ) : ?>


                        <?php

                        $question = get_post(
                            $question_id
                        );

                        if (! $question) {
                            continue;
                        }

                        $bth_question_render_index = $bth_rendered_question_index;
                        $bth_rendered_question_index++;

                        $options = array(
                            'A' => get_post_meta(
                                $question_id,
                                '_bth_cbt_option_a',
                                true
                            ),

                            'B' => get_post_meta(
                                $question_id,
                                '_bth_cbt_option_b',
                                true
                            ),

                            'C' => get_post_meta(
                                $question_id,
                                '_bth_cbt_option_c',
                                true
                            ),

                            'D' => get_post_meta(
                                $question_id,
                                '_bth_cbt_option_d',
                                true
                            ),

                            'E' => get_post_meta(
                                $question_id,
                                '_bth_cbt_option_e',
                                true
                            ),
                        );

                        $selected_answer = isset(
                            $answers[$question_id]
                        )
                            ? $answers[$question_id]
                            : '';

                        $rich_content = bth_cbt_get_question_rich_content($question_id);
                        $rich_options = $rich_content['options_html'];
                        $current_subject_id = isset($session['question_subjects'][$question_id]) ? absint($session['question_subjects'][$question_id]) : 0;
                        $current_subject_name = isset($session['subject_names'][$current_subject_id]) ? $session['subject_names'][$current_subject_id] : 'Subject';

                        ?>

                        <?php if ($current_subject_id !== $bth_previous_subject_id) : ?>
                            <?php if ($bth_subject_group_open) : ?>
                                </div>
                            <?php endif; ?>

                            <div
                                class="bth-cbt-subject-group"
                                data-subject-id="<?php echo esc_attr($current_subject_id); ?>">
                                <div class="bth-cbt-subject-section-heading">
                                    <?php echo esc_html($current_subject_name); ?>
                                </div>

                            <?php
                            $bth_previous_subject_id = $current_subject_id;
                            $bth_subject_group_open = true;
                            ?>
                        <?php endif; ?>

                        <div
                            class="bth-cbt-question-card"
                            data-question-index="<?php echo esc_attr($bth_question_render_index); ?>"
                            data-subject-id="<?php echo esc_attr($current_subject_id); ?>"
                            id="bth-cbt-question-<?php
                                                    echo esc_attr(
                                                        $index + 1
                                                    );
                                                    ?>">

                            <div class="bth-cbt-question-number">
                                <?php
                                $question_subject_id = isset($session['question_subjects'][$question_id]) ? absint($session['question_subjects'][$question_id]) : 0;
                                $question_subject_name = isset($session['subject_names'][$question_subject_id]) ? $session['subject_names'][$question_subject_id] : '';
                                ?>
                                <?php if ($question_subject_name) : ?>
                                    <span class="bth-cbt-question-subject"><?php echo esc_html($question_subject_name); ?></span>
                                <?php endif; ?>

                                Question

                                <?php
                                echo esc_html(
                                    $index + 1
                                );
                                ?>

                                of

                                <?php
                                echo esc_html(
                                    count(
                                        $question_ids
                                    )
                                );
                                ?>

                            </div>


                            <div class="bth-cbt-question-text">

                                <?php
                                echo wp_kses_post(
                                    $rich_content['question_html']
                                );
                                ?>

                            </div>


                            <div class="bth-cbt-options">


                                <?php foreach (
                                    $options
                                    as $letter => $option
                                ) :
                                    if ('' === trim((string) $option)) {
                                        continue;
                                    }
                                ?>


                                    <label
                                        class="bth-cbt-option<?php
                                                                echo (
                                                                    $selected_answer ===
                                                                    $letter
                                                                )
                                                                    ? ' selected'
                                                                    : '';
                                                                ?>">

                                        <input
                                            type="radio"
                                            name="bth_cbt_answers[<?php
                                                                    echo esc_attr(
                                                                        $question_id
                                                                    );
                                                                    ?>]"
                                            value="<?php
                                                    echo esc_attr(
                                                        $letter
                                                    );
                                                    ?>"
                                            <?php
                                            checked(
                                                $selected_answer,
                                                $letter
                                            );
                                            ?>>


                                        <span class="bth-cbt-option-letter">

                                            <?php
                                            echo esc_html(
                                                $letter
                                            );
                                            ?>

                                        </span>


                                        <span class="bth-cbt-option-text">

                                            <?php
                                            echo wp_kses_post(
                                                isset($rich_options[$letter]) && '' !== trim($rich_options[$letter])
                                                    ? $rich_options[$letter]
                                                    : esc_html($option)
                                            );
                                            ?>

                                        </span>

                                    </label>


                                <?php endforeach; ?>


                            </div>


                        </div>


                    <?php endforeach; ?>

                    <?php if ($bth_subject_group_open) : ?>
                        </div>
                    <?php endif; ?>

                </div>


                <div class="bth-cbt-question-pager bth-cbt-question-pager-bottom" id="bth-cbt-question-pager-bottom">
                    <button type="button" class="bth-cbt-page-button" data-page-action="previous" disabled>← Previous</button>
                    <span class="bth-cbt-page-indicator" aria-live="polite">Page 1</span>
                    <button type="button" class="bth-cbt-page-button" data-page-action="next">Next →</button>
                </div>

                <div
                    id="bth-cbt-auto-save-status"
                    class="bth-cbt-auto-save-status">
                    Your answers will be saved automatically.
                </div>


                <div class="bth-cbt-exam-actions">


                    <button
                        type="submit"
                        name="bth_cbt_student_action"
                        value="save_answers"
                        class="bth-cbt-save-button">

                        Save Answers

                    </button>


                    <button
                        type="submit"
                        name="bth_cbt_student_action"
                        value="submit_exam"
                        id="bth-cbt-submit-exam"
                        class="bth-cbt-submit-button">

                        Submit Examination

                    </button>


                </div>


            </form>


        </div>


        <script>
            document.addEventListener(
                'DOMContentLoaded',
                function() {

                    const timerElement =
                        document.getElementById(
                            'bth-cbt-exam-timer'
                        );

                    const examForm =
                        document.getElementById(
                            'bth-cbt-exam-form'
                        );

                    const submitButton =
                        document.getElementById(
                            'bth-cbt-submit-exam'
                        );

                    const saveStatus =
                        document.getElementById(
                            'bth-cbt-auto-save-status'
                        );

                    if (
                        !timerElement ||
                        !examForm ||
                        !submitButton
                    ) {
                        return;
                    }


                    let remainingTime =
                        parseInt(
                            timerElement.dataset.time,
                            10
                        );

                    if (isNaN(remainingTime)) {
                        remainingTime = 0;
                    }

                    // Use the server-provided deadline rather than decrementing a
                    // counter. This remains accurate when a browser tab is inactive
                    // and its JavaScript timers are throttled.
                    const expiresAt = parseInt(timerElement.dataset.expiresAt, 10);
                    const deadline = Number.isFinite(expiresAt) && expiresAt > 0 ?
                        expiresAt * 1000 :
                        Date.now() + (remainingTime * 1000);

                    let submissionStarted = false;
                    let automaticSubmission = false;

                    function submitAutomatically() {
                        if (submissionStarted) return;

                        automaticSubmission = true;

                        // Do not let browser-side validation prevent a timed exam
                        // from reaching the server at its deadline.
                        examForm.noValidate = true;

                        if (typeof examForm.requestSubmit === 'function') {
                            examForm.requestSubmit(submitButton);
                        } else {
                            submitButton.click();
                        }
                    }

                    /*
                     * Deadline-based timer. The server remains authoritative and
                     * will finalize an expired session using answers saved before
                     * the deadline.
                     */
                    function updateTimer() {
                        remainingTime = Math.max(
                            0,
                            Math.ceil((deadline - Date.now()) / 1000)
                        );

                        const minutes = Math.floor(remainingTime / 60);
                        const seconds = remainingTime % 60;

                        timerElement.textContent =
                            String(minutes).padStart(2, '0') +
                            ':' +
                            String(seconds).padStart(2, '0');

                        if (remainingTime <= 300) {
                            timerElement.classList.add('warning');
                        }

                        if (remainingTime <= 0) {
                            timerElement.textContent = '00:00';
                            submitAutomatically();
                            return false;
                        }

                        return true;
                    }

                    updateTimer();

                    const timerInterval = setInterval(function() {
                        if (!updateTimer()) {
                            clearInterval(timerInterval);
                        }
                    }, 250);

                    // Browsers may throttle timers in background tabs. Recheck
                    // the absolute deadline whenever the page becomes active.
                    window.addEventListener('focus', updateTimer);
                    document.addEventListener('visibilitychange', function() {
                        if (!document.hidden) {
                            updateTimer();
                        }
                    });
                    window.addEventListener('pageshow', updateTimer);


                    /*
                     * Smart question pagination: default 5, student can choose 3-5.
                     */
                    const questionCards = Array.from(
                        examForm.querySelectorAll('.bth-cbt-question-card')
                    );
                    const subjectGroups = Array.from(
                        examForm.querySelectorAll('.bth-cbt-subject-group')
                    );
                    const pagerElements = Array.from(
                        document.querySelectorAll('.bth-cbt-question-pager')
                    );
                    const pageSizeSelect = document.querySelector('.bth-cbt-page-size');
                    let pageSize = pageSizeSelect ? parseInt(pageSizeSelect.value, 10) : 5;
                    let currentPage = 0;

                    function renderQuestionPage() {
                        const totalPages = Math.max(1, Math.ceil(questionCards.length / pageSize));
                        currentPage = Math.min(Math.max(currentPage, 0), totalPages - 1);
                        const pageStart = currentPage * pageSize;
                        const pageEnd = Math.min(questionCards.length, pageStart + pageSize);

                        questionCards.forEach(function(card, index) {
                            card.style.display = (index >= pageStart && index < pageEnd) ? '' : 'none';
                        });

                        /*
                         * Keep subject questions in their own contiguous group.
                         * Show the group's heading whenever that group has at least
                         * one question on the current page. This repeats the heading
                         * naturally when a subject continues onto another page and
                         * preserves the correct order when a page crosses subjects.
                         */
                        subjectGroups.forEach(function(group) {
                            const visibleQuestion = Array.from(
                                group.querySelectorAll('.bth-cbt-question-card')
                            ).some(function(card) {
                                return card.style.display !== 'none';
                            });
                            group.style.display = visibleQuestion ? '' : 'none';
                        });

                        pagerElements.forEach(function(pager) {
                            const indicator = pager.querySelector('.bth-cbt-page-indicator');
                            const previous = pager.querySelector('[data-page-action="previous"]');
                            const next = pager.querySelector('[data-page-action="next"]');
                            if (indicator) indicator.textContent = 'Page ' + (currentPage + 1) + ' of ' + totalPages;
                            if (previous) previous.disabled = currentPage <= 0;
                            if (next) next.disabled = currentPage >= totalPages - 1;
                        });
                    }

                    pagerElements.forEach(function(pager) {
                        pager.addEventListener('click', function(event) {
                            const button = event.target.closest('[data-page-action]');
                            if (!button || button.disabled) return;
                            currentPage += button.dataset.pageAction === 'next' ? 1 : -1;
                            renderQuestionPage();
                            const examHeader = document.querySelector('.bth-cbt-exam-header');
                            if (examHeader) examHeader.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start'
                            });
                        });
                    });

                    if (pageSizeSelect) {
                        pageSizeSelect.addEventListener('change', function() {
                            pageSize = Math.min(5, Math.max(3, parseInt(this.value, 10) || 5));
                            currentPage = 0;
                            renderQuestionPage();
                        });
                    }

                    document.querySelectorAll('.bth-cbt-question-nav-item').forEach(function(navItem) {
                        navItem.addEventListener('click', function(event) {
                            event.preventDefault();
                            const number = parseInt(this.dataset.questionNumber, 10) || 1;
                            currentPage = Math.floor((number - 1) / pageSize);
                            renderQuestionPage();
                            const target = questionCards[number - 1];
                            if (target) target.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start'
                            });
                        });
                    });
                    renderQuestionPage();

                    /*
                     * Manual submission requires confirmation. Automatic submission
                     * bypasses that confirmation, and the form-level guard prevents
                     * duplicate submissions without disabling the submitter before
                     * the browser serializes the form.
                     */
                    submitButton.addEventListener('click', function(event) {
                        if (automaticSubmission) {
                            return;
                        }

                        if (remainingTime > 0 && !window.confirm('Are you sure you want to submit your examination? You cannot change your answers after submission.')) {
                            event.preventDefault();
                        }
                    });

                    examForm.addEventListener('submit', function(event) {
                        if (submissionStarted) {
                            event.preventDefault();
                            return;
                        }

                        submissionStarted = true;
                        submitButton.textContent = 'Submitting examination... Please wait';
                        submitButton.classList.add('bth-cbt-processing');
                    });

                    /*
                     * Reliable sequential autosave queue. This prevents overlapping requests
                     * from overwriting a newer session transient with an older one.
                     */
                    const answerInputs = examForm.querySelectorAll('input[type="radio"]');
                    const pendingAnswers = new Map();
                    let saveQueueRunning = false;
                    let saveDebounceTimer = null;

                    function processSaveQueue() {
                        if (saveQueueRunning || pendingAnswers.size === 0) return;
                        saveQueueRunning = true;
                        const entry = pendingAnswers.entries().next().value;
                        const questionId = entry[0];
                        const answer = entry[1];
                        pendingAnswers.delete(questionId);
                        const formData = new FormData();
                        formData.append('action', 'bth_cbt_save_student_answer');
                        formData.append('nonce', document.getElementById('bth_cbt_answers_nonce').value);
                        formData.append('question_id', questionId);
                        formData.append('answer', answer);
                        fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
                                method: 'POST',
                                body: formData
                            })
                            .then(function(response) {
                                return response.json();
                            })
                            .then(function(data) {
                                if (data.success) {
                                    if (saveStatus) {
                                        saveStatus.textContent = pendingAnswers.size ? 'Saving remaining answers...' : 'All answers saved.';
                                        saveStatus.className = 'bth-cbt-auto-save-status saved';
                                    }
                                } else if (saveStatus) {
                                    saveStatus.textContent = data.data && data.data.message ? data.data.message : 'Unable to save answer.';
                                    saveStatus.className = 'bth-cbt-auto-save-status error';
                                }
                            })
                            .catch(function() {
                                if (saveStatus) {
                                    saveStatus.textContent = 'Connection issue. Answers will also be submitted with your examination.';
                                    saveStatus.className = 'bth-cbt-auto-save-status error';
                                }
                            })
                            .finally(function() {
                                saveQueueRunning = false;
                                if (pendingAnswers.size) processSaveQueue();
                            });
                    }

                    answerInputs.forEach(function(input) {
                        input.addEventListener('change', function() {
                            const questionCard = input.closest('.bth-cbt-question-card');
                            if (questionCard) questionCard.classList.add('answered');
                            const questionNumber = questionCard ? questionCard.id.replace('bth-cbt-question-', '') : '';
                            const navigationItem = document.querySelector('.bth-cbt-question-nav-item[data-question-number="' + questionNumber + '"]');
                            if (navigationItem) navigationItem.classList.add('answered');
                            if (questionCard) {
                                questionCard.querySelectorAll('.bth-cbt-option').forEach(function(label) {
                                    label.classList.remove('selected');
                                });
                                const selectedLabel = input.closest('.bth-cbt-option');
                                if (selectedLabel) selectedLabel.classList.add('selected');
                            }
                            const questionMatch = input.name.match(/\d+/);
                            if (questionMatch) pendingAnswers.set(questionMatch[0], input.value);
                            if (saveStatus) {
                                saveStatus.textContent = 'Answer saved locally. Syncing...';
                                saveStatus.className = 'bth-cbt-auto-save-status saving';
                            }
                            clearTimeout(saveDebounceTimer);
                            saveDebounceTimer = setTimeout(processSaveQueue, 250);
                        });
                    });


                }
            );
        </script>


    <?php

        return ob_get_clean();
    }


    /*
     * ======================================
     * EXAMINATION SELECTION
     * ======================================
     */

    ?>


    <div class="bth-cbt-exam-selection">
        <?php echo $message; ?>
        <div class="bth-cbt-selection-header">
            <h2>Start Practice</h2>
            <p>Choose General Practice or an examination category, then select subjects from the central subject library.</p>
        </div>
        <form method="post" class="bth-cbt-selection-form">
            <?php wp_nonce_field('bth_cbt_start_exam', 'bth_cbt_start_exam_nonce'); ?>
            <input type="hidden" name="bth_cbt_student_action" value="start_exam">
            <div class="bth-cbt-selection-field">
                <label for="bth-cbt-category-select">Practice Category</label>
                <select name="bth_cbt_exam_category" id="bth-cbt-category-select">
                    <option value="0">General Practice</option>
                    <?php foreach (bth_cbt_get_student_exam_categories() as $category) : ?>
                        <option value="<?php echo esc_attr($category->term_id); ?>"><?php echo esc_html($category->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="bth-cbt-selection-field">
                <label>Subjects (Select up to 4)</label>
                <div id="bth-cbt-subject-options" class="bth-cbt-subject-options">
                    <?php
                    $all_subjects = get_posts(array('post_type' => 'bth_subject', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC'));
                    foreach ($all_subjects as $subject) :
                        $subject_terms = wp_get_post_terms($subject->ID, 'bth_exam_category', array('fields' => 'ids'));
                        if (is_wp_error($subject_terms)) {
                            $subject_terms = array();
                        }
                        $category_data = implode(',', array_map('absint', $subject_terms));
                    ?>
                        <label class="bth-cbt-subject-choice" data-categories="<?php echo esc_attr($category_data); ?>" data-general="<?php echo empty($subject_terms) ? '1' : '0'; ?>">
                            <input type="checkbox" name="bth_cbt_subjects[]" value="<?php echo esc_attr($subject->ID); ?>">
                            <span><?php echo esc_html($subject->post_title); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="bth-cbt-selection-help">Choose 1–4 subjects. General Practice displays subjects not assigned to an examination category.</p>
            </div>
            <div class="bth-cbt-selection-field">
                <label for="bth-cbt-question-count">Questions per subject</label>
                <select name="bth_cbt_question_count" id="bth-cbt-question-count">
                    <option value="5">5 questions</option>
                    <option value="10">10 questions</option>
                    <option value="15">15 questions</option>
                    <option value="20" selected>20 questions</option>
                    <option value="30">30 questions</option>
                    <option value="40">40 questions</option>
                </select>
            </div>
            <div class="bth-cbt-exam-information">
                <div><strong>Questions</strong><span id="bth-cbt-total-questions">Select subjects</span></div>
                <div><strong>Duration</strong><span id="bth-cbt-total-duration">Select subjects first</span></div>
                <div><strong>Question Type</strong><span>Multiple Choice</span></div>
            </div>
            <button type="submit" class="bth-cbt-start-button">Start Practice</button>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const categorySelect = document.getElementById('bth-cbt-category-select');
            const subjectOptions = document.querySelectorAll('.bth-cbt-subject-choice');
            const countSelect = document.getElementById('bth-cbt-question-count');
            const totalQuestions = document.getElementById('bth-cbt-total-questions');
            const totalDuration = document.getElementById('bth-cbt-total-duration');
            if (!categorySelect || !countSelect) return;

            function updateSelection() {
                subjectOptions.forEach(function(item) {
                    const category = categorySelect.value;
                    const categories = (item.dataset.categories || '').split(',').filter(Boolean);
                    const matches = category === '0' ? item.dataset.general === '1' : categories.includes(category);
                    item.hidden = !matches;
                    if (!matches) item.querySelector('input').checked = false;
                });
                updateCount();
            }

            function updateCount() {
                const selected = document.querySelectorAll('.bth-cbt-subject-choice:not([hidden]) input:checked').length;
                const perSubject = parseInt(countSelect.value, 10) || 20;
                const total = selected * perSubject;
                totalQuestions.textContent = selected ? perSubject + ' per subject (' + total + ' total)' : 'Select subjects';
                totalDuration.textContent = total ? Math.max(10, total) + ' minutes' : 'Select subjects first';
            }
            subjectOptions.forEach(function(item) {
                item.querySelector('input').addEventListener('change', function() {
                    const checked = document.querySelectorAll('.bth-cbt-subject-choice:not([hidden]) input:checked');
                    if (checked.length > 4) {
                        this.checked = false;
                        alert('You can select a maximum of four subjects.');
                    }
                    updateCount();
                });
            });
            categorySelect.addEventListener('change', updateSelection);
            countSelect.addEventListener('change', updateCount);
            updateSelection();
        });
    </script>

    <?php


    /*
     * Handle starting examination.
     */
    if (
        isset($_POST['bth_cbt_student_action']) &&
        'start_exam' === sanitize_text_field(
            wp_unslash(
                $_POST['bth_cbt_student_action']
            )
        )
    ) {

        if (
            isset($_POST['bth_cbt_start_exam_nonce']) &&
            wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash(
                        $_POST['bth_cbt_start_exam_nonce']
                    )
                ),
                'bth_cbt_start_exam'
            )
        ) {

            $category_id = isset($_POST['bth_cbt_exam_category']) ? absint($_POST['bth_cbt_exam_category']) : 0;

            $subject_ids = isset($_POST['bth_cbt_subjects']) ? array_map('absint', (array) wp_unslash($_POST['bth_cbt_subjects'])) : array();
            $question_count = isset($_POST['bth_cbt_question_count']) ? absint($_POST['bth_cbt_question_count']) : 20;


            if (! empty($subject_ids) && count($subject_ids) <= 4) {

                $session = bth_cbt_start_student_exam($category_id, $subject_ids, $question_count);


                if ($session) {

                    /*
                     * Use a GET request after creating the session. This avoids
                     * the browser repeating the POST when the student refreshes
                     * the examination page. replace() also prevents returning
                     * to the form-submission response with the Back button.
                     */
                    echo '<script>
                        (function() {
                            const nextUrl = new URL(window.location.href);
                            nextUrl.searchParams.set("bth_exam_started", "1");
                            window.location.replace(nextUrl.toString());
                        })();
                    </script>';
                } else {

                    echo '
                    <div class="bth-cbt-error-message">
                        The selected subjects do not have enough approved questions, or the selection is invalid. Please choose different subjects or a smaller question count.
                    </div>';
                }
            }
        }
    }


    return ob_get_clean();
}


/**
 * Register shortcode.
 */
add_shortcode(
    'bth_cbt_examination',
    'bth_cbt_student_examination_shortcode'
);


/**
 * ==========================================
 * EXAMINATION STYLES
 * ==========================================
 */


/**
 * Add examination styles.
 */
function bth_cbt_student_exam_styles()
{

    ?>

    <style>
        /* GENERAL */

        .bth-cbt-active-exam,
        .bth-cbt-exam-selection,
        .bth-cbt-results {

            max-width: 1000px;

            margin: 30px auto;

            font-family: inherit;

            color: #1C4668;

        }


        .bth-cbt-message {

            background: #F3F4F6;

            padding: 25px;

            border-radius: 12px;

            text-align: center;

        }


        .bth-cbt-success-message {

            background: #DCFCE7;

            color: #166534;

            padding: 15px 20px;

            border-radius: 8px;

            margin-bottom: 20px;

        }


        .bth-cbt-error-message {

            background: #FEE2E2;

            color: #991B1B;

            padding: 15px 20px;

            border-radius: 8px;

            margin-top: 20px;

        }


        .bth-cbt-subject-options {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .bth-cbt-subject-choice {
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid #D1D5DB;
            border-radius: 8px;
            padding: 12px;
            cursor: pointer;
        }

        .bth-cbt-subject-choice[hidden] {
            display: none !important;
        }

        .bth-cbt-selection-help {
            color: #6B7280;
            font-size: 13px;
            margin-top: 8px;
        }

        .bth-cbt-question-subject,
        .bth-cbt-review-subject {
            display: inline-block;
            background: #EFF6FF;
            color: #1C4668;
            border-radius: 5px;
            padding: 4px 8px;
            margin: 0 8px 8px 0;
            font-size: 13px;
        }

        .bth-cbt-subject-results {
            margin: 20px 0;
        }

        .bth-cbt-subject-results .bth-cbt-summary-box {
            min-width: 130px;
        }

        @media (max-width: 600px) {
            .bth-cbt-subject-options {
                grid-template-columns: 1fr;
            }
        }

        /* SELECTION */

        .bth-cbt-selection-header {

            text-align: center;

            margin-bottom: 30px;

        }


        .bth-cbt-selection-header h2 {

            color: #1C4668;

            font-size: 30px;

            margin-bottom: 10px;

        }


        .bth-cbt-selection-form {

            background: #FFFFFF;

            border: 1px solid #E5E7EB;

            border-radius: 14px;

            padding: 30px;

            box-shadow: 0 4px 15px rgba(0,
                    0,
                    0,
                    0.04);

        }


        .bth-cbt-selection-field {

            margin-bottom: 25px;

        }


        .bth-cbt-selection-field label {

            display: block;

            font-weight: 600;

            margin-bottom: 10px;

            color: #1C4668;

        }


        .bth-cbt-selection-field select {

            width: 100%;

            padding: 14px;

            border: 1px solid #D1D5DB;

            border-radius: 8px;

            background: #FFFFFF;

            font-size: 16px;

        }


        .bth-cbt-exam-information {

            display: grid;

            grid-template-columns: repeat(3,
                    1fr);

            gap: 15px;

            background: #F3F4F6;

            padding: 20px;

            border-radius: 10px;

            margin: 25px 0;

        }


        .bth-cbt-exam-information div {

            display: flex;

            flex-direction: column;

            gap: 5px;

        }


        .bth-cbt-exam-information strong {

            color: #1C4668;

        }


        .bth-cbt-exam-information span {

            color: #6B7280;

        }


        /* BUTTONS */

        .bth-cbt-start-button,
        .bth-cbt-save-button,
        .bth-cbt-submit-button {

            border: none;

            border-radius: 8px;

            padding: 14px 25px;

            font-size: 16px;

            font-weight: 600;

            cursor: pointer;

            transition: 0.2s ease;

        }


        .bth-cbt-start-button {

            background: #F97316;

            color: #FFFFFF;

            width: 100%;

        }


        .bth-cbt-start-button:hover {

            background: #EA580C;

        }


        .bth-cbt-save-button {

            background: #1C4668;

            color: #FFFFFF;

        }


        .bth-cbt-save-button:hover {

            background: #163650;

        }


        .bth-cbt-submit-button {

            background: #F97316;

            color: #FFFFFF;

        }


        .bth-cbt-submit-button:hover {

            background: #EA580C;

        }


        /* EXAM HEADER */

        .bth-cbt-exam-header {

            display: flex;

            justify-content: space-between;

            align-items: center;

            gap: 20px;

            background: #1C4668;

            color: #FFFFFF;

            padding: 25px;

            border-radius: 12px;

            margin-bottom: 25px;

        }


        .bth-cbt-exam-title h2 {

            color: #FFFFFF;

            margin: 0 0 10px;

        }


        .bth-cbt-exam-title p {

            color: #E5E7EB;

            margin: 0;

        }


        .bth-cbt-exam-timer {

            background: #FFFFFF;

            color: #1C4668;

            padding: 15px 25px;

            border-radius: 10px;

            text-align: center;

            min-width: 120px;

        }


        .bth-cbt-exam-timer span {

            display: block;

            font-size: 13px;

            margin-bottom: 5px;

        }


        .bth-cbt-exam-timer strong {

            font-size: 26px;

        }


        .bth-cbt-exam-timer.warning {

            color: #DC2626;

        }


        /* QUESTION NAVIGATION */

        .bth-cbt-question-navigation {

            background: #F3F4F6;

            padding: 20px;

            border-radius: 12px;

            margin-bottom: 25px;

        }


        .bth-cbt-question-navigation h3 {

            margin-top: 0;

            color: #1C4668;

        }


        .bth-cbt-question-nav-grid {

            display: flex;

            flex-wrap: wrap;

            gap: 10px;

        }


        .bth-cbt-question-nav-item {

            display: flex;

            align-items: center;

            justify-content: center;

            width: 42px;

            height: 42px;

            border-radius: 8px;

            background: #FFFFFF;

            border: 1px solid #D1D5DB;

            color: #1C4668;

            text-decoration: none;

            font-weight: 600;

        }


        .bth-cbt-question-nav-item.answered {

            background: #1C4668;

            color: #FFFFFF;

            border-color: #1C4668;

        }


        /* RICH QUESTION CONTENT: TABLES, IMAGES, DIAGRAMS */

        .bth-cbt-question-text img,
        .bth-cbt-option-text img,
        .bth-cbt-review-question-text img,
        .bth-cbt-review-option img,
        .bth-cbt-explanation-content img {
            max-width: 100%;
            height: auto;
            display: inline-block;
            vertical-align: middle;
        }

        .bth-cbt-question-text table,
        .bth-cbt-option-text table,
        .bth-cbt-review-question-text table,
        .bth-cbt-review-option table,
        .bth-cbt-explanation-content table {
            display: block;
            max-width: 100%;
            overflow-x: auto;
            border-collapse: collapse;
            margin: 15px 0;
            width: max-content;
        }

        .bth-cbt-question-text th,
        .bth-cbt-question-text td,
        .bth-cbt-option-text th,
        .bth-cbt-option-text td,
        .bth-cbt-review-question-text th,
        .bth-cbt-review-question-text td,
        .bth-cbt-review-option th,
        .bth-cbt-review-option td,
        .bth-cbt-explanation-content th,
        .bth-cbt-explanation-content td {
            border: 1px solid #D1D5DB;
            padding: 8px 10px;
            text-align: left;
        }

        .bth-cbt-question-text p,
        .bth-cbt-option-text p,
        .bth-cbt-review-question-text p,
        .bth-cbt-review-option p,
        .bth-cbt-explanation-content p {
            margin: 0 0 12px;
        }

        .bth-cbt-question-text ul,
        .bth-cbt-question-text ol,
        .bth-cbt-explanation-content ul,
        .bth-cbt-explanation-content ol {
            padding-left: 25px;
            margin: 10px 0;
        }

        /* QUESTIONS */

        .bth-cbt-subject-group {
            display: block;
            margin: 0 0 12px;
        }

        .bth-cbt-subject-section-heading {
            margin: 24px 0 14px;
            padding: 12px 16px;
            background: #F1F5F9;
            border-left: 4px solid #2563EB;
            border-radius: 6px;
            color: #1C4668;
            font-size: 16px;
            font-weight: 700;
        }

        .bth-cbt-question-card {

            background: #FFFFFF;

            border: 1px solid #E5E7EB;

            border-radius: 12px;

            padding: 25px;

            margin-bottom: 25px;

        }


        .bth-cbt-question-number {

            color: #F97316;

            font-weight: 700;

            margin-bottom: 15px;

        }


        .bth-cbt-question-text {

            font-size: 17px;

            line-height: 1.7;

            margin-bottom: 25px;

            color: #1C4668;

        }


        .bth-cbt-options {

            display: flex;

            flex-direction: column;

            gap: 12px;

        }


        .bth-cbt-option {

            display: flex;

            align-items: center;

            gap: 15px;

            padding: 15px;

            border: 1px solid #D1D5DB;

            border-radius: 8px;

            cursor: pointer;

            transition: 0.2s ease;

        }


        .bth-cbt-option:hover {

            border-color: #F97316;

            background: #FFF7ED;

        }


        .bth-cbt-option.selected {

            border-color: #1C4668;

            background: #EFF6FF;

        }


        .bth-cbt-option input {

            margin: 0;

        }


        .bth-cbt-option-letter {

            display: flex;

            align-items: center;

            justify-content: center;

            min-width: 32px;

            height: 32px;

            border-radius: 50%;

            background: #F3F4F6;

            font-weight: 700;

            color: #1C4668;

        }


        .bth-cbt-option-text {
            flex: 1;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .bth-cbt-option-text table {
            display: block;
            max-width: 100%;
            overflow-x: auto;
            border-collapse: collapse;
        }


        /* AUTO SAVE STATUS */

        .bth-cbt-auto-save-status {

            padding: 12px 15px;

            margin: 15px 0;

            border-radius: 8px;

            font-size: 14px;

            background: #F3F4F6;

            color: #6B7280;

            transition: 0.2s ease;

        }


        .bth-cbt-auto-save-status.saving {

            background: #FEF3C7;

            color: #92400E;

        }


        .bth-cbt-auto-save-status.saved {

            background: #DCFCE7;

            color: #166534;

        }


        .bth-cbt-auto-save-status.error {

            background: #FEE2E2;

            color: #991B1B;

        }


        /* ACTIONS */

        .bth-cbt-exam-actions {

            display: flex;

            justify-content: space-between;

            gap: 15px;

            padding: 20px 0;

        }


        /* RESULTS */

        .bth-cbt-results {

            background: #FFFFFF;

            border: 1px solid #E5E7EB;

            border-radius: 14px;

            padding: 30px;

        }


        .bth-cbt-results-header {

            text-align: center;

            margin-bottom: 30px;

        }


        .bth-cbt-results-header h2 {

            color: #1C4668;

        }


        .bth-cbt-score-card {

            text-align: center;

            padding: 30px;

            background: #F3F4F6;

            border-radius: 12px;

            margin-bottom: 25px;

        }


        .bth-cbt-score-circle {

            width: 150px;

            height: 150px;

            border-radius: 50%;

            background: #1C4668;

            color: #FFFFFF;

            display: flex;

            align-items: center;

            justify-content: center;

            margin: 0 auto 20px;

        }


        .bth-cbt-score-circle span {

            font-size: 35px;

            font-weight: 700;

        }


        .bth-cbt-result-summary {

            display: grid;

            grid-template-columns: repeat(3,
                    1fr);

            gap: 15px;

            margin-bottom: 35px;

        }


        .bth-cbt-summary-box {

            padding: 20px;

            border-radius: 10px;

            text-align: center;

            display: flex;

            flex-direction: column;

            gap: 8px;

        }


        .bth-cbt-summary-number {

            font-size: 30px;

            font-weight: 700;

        }


        .bth-cbt-summary-box.correct {

            background: #DCFCE7;

            color: #166534;

        }


        .bth-cbt-summary-box.wrong {

            background: #FEE2E2;

            color: #991B1B;

        }


        .bth-cbt-summary-box.unanswered {

            background: #FEF3C7;

            color: #92400E;

        }

        .bth-cbt-summary-box.unmarked {

            background: #EDE9FE;

            color: #5B21B6;

        }


        /* REVIEW */

        .bth-cbt-review h3 {

            margin-bottom: 25px;

        }


        .bth-cbt-review-question {

            border: 1px solid #E5E7EB;

            border-radius: 10px;

            padding: 20px;

            margin-bottom: 20px;

        }


        .bth-cbt-review-heading {

            display: flex;

            justify-content: space-between;

            gap: 15px;

            margin-bottom: 15px;

        }


        .bth-cbt-review-status {

            font-weight: 700;

        }


        .bth-cbt-review-status.correct {

            color: #16A34A;

        }


        .bth-cbt-review-status.wrong {

            color: #DC2626;

        }


        .bth-cbt-review-status.unanswered {

            color: #D97706;

        }

        .bth-cbt-review-status.unmarked {

            color: #6D28D9;

        }


        .bth-cbt-review-question-text {

            line-height: 1.7;

            margin-bottom: 20px;

        }


        .bth-cbt-review-options {

            display: flex;

            flex-direction: column;

            gap: 10px;

        }


        .bth-cbt-review-option {

            padding: 12px;

            border-radius: 8px;

            background: #F3F4F6;

        }


        .bth-cbt-review-option.correct-option {

            background: #DCFCE7;

            border: 1px solid #16A34A;

        }


        .bth-cbt-review-option.selected-unmarked-option {

            border: 2px solid #6366F1;

            background: #EEF2FF;

        }


        .bth-cbt-review-option.wrong-option {

            background: #FEE2E2;

            border: 1px solid #DC2626;

        }


        .bth-cbt-answer-information {

            margin-top: 20px;

            padding: 15px;

            background: #F3F4F6;

            border-radius: 8px;

        }


        .bth-cbt-explanation {

            margin-top: 15px;

            padding: 15px;

            background: #EFF6FF;

            border-radius: 8px;

        }


        .bth-cbt-explanation-content> :last-child {
            margin-bottom: 0;
        }


        .bth-cbt-result-footer {

            margin-top: 30px;

            text-align: center;

        }


        /* MOBILE */


        .bth-cbt-question-pager {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
            margin: 18px 0;
            padding: 14px;
            background: #F3F4F6;
            border-radius: 10px;
        }

        .bth-cbt-page-button {
            border: 0;
            border-radius: 7px;
            padding: 10px 16px;
            background: #1C4668;
            color: #fff;
            font-weight: 600;
            cursor: pointer;
        }

        .bth-cbt-page-button:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .bth-cbt-page-indicator {
            font-weight: 600;
            color: #1C4668;
            min-width: 90px;
            text-align: center;
        }

        .bth-cbt-page-size-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 14px;
        }

        .bth-cbt-page-size {
            padding: 6px 8px;
            border: 1px solid #D1D5DB;
            border-radius: 6px;
        }

        .bth-cbt-submit-button.bth-cbt-processing {
            opacity: .75;
            cursor: wait;
        }

        @media (max-width: 600px) {
            .bth-cbt-question-pager {
                gap: 8px;
            }

            .bth-cbt-page-button {
                padding: 9px 12px;
            }

            .bth-cbt-page-size-label {
                width: 100%;
                justify-content: center;
            }
        }

        @media screen and (max-width: 768px) {


            .bth-cbt-selection-form,
            .bth-cbt-results {

                padding: 20px;

            }


            .bth-cbt-exam-header {

                flex-direction: column;

                align-items: stretch;

            }


            .bth-cbt-exam-timer {

                width: auto;

            }


            .bth-cbt-exam-information {

                grid-template-columns: 1fr;

            }


            .bth-cbt-exam-actions {

                flex-direction: column;

            }


            .bth-cbt-exam-actions button {

                width: 100%;

            }


            .bth-cbt-result-summary {

                grid-template-columns: 1fr;

            }


            .bth-cbt-question-card {

                padding: 18px;

            }


            .bth-cbt-question-text {

                font-size: 16px;

            }


        }
    </style>

<?php

}

add_action(
    'wp_head',
    'bth_cbt_student_exam_styles'
);
