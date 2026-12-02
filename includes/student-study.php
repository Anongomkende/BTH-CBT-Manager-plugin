<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Number of past-question years free (non-subscribing) users may access.
 */
function bth_cbt_get_free_year_limit()
{
    return absint(
        apply_filters('bth_cbt_free_year_limit', 2)
    );
}

/**
 * Whether the current user has full (subscriber) year access.
 */
function bth_cbt_user_has_full_study_access()
{
    if (
        function_exists('bth_cbt_current_user_can_access_platform')
        && bth_cbt_current_user_can_access_platform()
    ) {
        return true;
    }
    return current_user_can('manage_options');
}

/**
 * Collect distinct examination years available across approved questions,
 * optionally restricted to a subject / category.
 *
 * @param array $filters Optional filters (subject_id, category_id).
 * @return array Years sorted descending.
 */
function bth_cbt_get_available_years($filters = array())
{
    global $wpdb;

    $meta_query = array(
        array(
            'key'     => '_bth_cbt_review_status',
            'value'   => 'approved',
            'compare' => '=',
        ),
        array(
            'key'     => '_bth_cbt_year',
            'value'   => '',
            'compare' => '!=',
        ),
    );

    if (! empty($filters['subject_id'])) {
        $meta_query[] = array(
            'key'     => '_bth_cbt_subject',
            'value'   => absint($filters['subject_id']),
            'compare' => '=',
        );
    } elseif (! empty($filters['category_id'])) {
        $subjects = get_posts(array(
            'post_type'      => 'bth_subject',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'tax_query'      => array(
                array(
                    'taxonomy' => 'bth_exam_category',
                    'field'    => 'term_id',
                    'terms'    => absint($filters['category_id']),
                ),
            ),
        ));
        if ($subjects) {
            $meta_query[] = array(
                'key'     => '_bth_cbt_subject',
                'value'   => $subjects,
                'compare' => 'IN',
            );
        }
    }

    $args = array(
        'post_type'      => 'bth_question',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => $meta_query,
    );

    $query = new WP_Query($args);
    $years = array();

    foreach ($query->posts as $post_id) {
        $year = get_post_meta($post_id, '_bth_cbt_year', true);
        $year = absint($year);
        if ($year) {
            $years[] = $year;
        }
    }

    $years = array_values(array_unique($years));
    rsort($years);

    return $years;
}

/**
 * Get topics available for a subject's approved questions.
 */
function bth_cbt_get_study_topics($subject_id = 0)
{
    $subject_id = absint($subject_id);

    $args = array(
        'taxonomy'   => 'bth_topic',
        'hide_empty' => true,
        'fields'     => 'id=>name',
    );

    if ($subject_id) {
        $question_ids = get_posts(array(
            'post_type'      => 'bth_question',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => array(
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
            ),
        ));

        if (empty($question_ids)) {
            return array();
        }

        $terms = wp_get_object_terms($question_ids, 'bth_topic', array(
            'fields'     => 'id=>name',
            'hide_empty' => true,
        ));
    } else {
        $terms = get_terms($args);
    }

    if (is_wp_error($terms) || empty($terms)) {
        return array();
    }

    return $terms;
}

/**
 * Fetch approved questions matching the study filters.
 *
 * @param array $filters subject_id, category_id, year, question_type, topic_id.
 * @param int   $count   Maximum questions to return.
 * @return array WP_Post objects, randomized.
 */
function bth_cbt_get_study_questions($filters = array(), $count = 40)
{
    $count = absint($count);
    if (! $count) {
        $count = 40;
    }

    $meta_query = array(
        array(
            'key'     => '_bth_cbt_review_status',
            'value'   => 'approved',
            'compare' => '=',
        ),
    );

    if (! empty($filters['subject_id'])) {
        $meta_query[] = array(
            'key'     => '_bth_cbt_subject',
            'value'   => absint($filters['subject_id']),
            'compare' => '=',
        );
    }

    if (! empty($filters['year']) && 'all' !== $filters['year']) {
        $meta_query[] = array(
            'key'     => '_bth_cbt_year',
            'value'   => absint($filters['year']),
            'compare' => '=',
        );
    } elseif (! empty($filters['allowed_years']) && is_array($filters['allowed_years'])) {
        $meta_query[] = array(
            'key'     => '_bth_cbt_year',
            'value'   => array_map('absint', $filters['allowed_years']),
            'compare' => 'IN',
        );
    }

    if (! empty($filters['question_type']) && 'all' !== $filters['question_type']) {
        $meta_query[] = array(
            'relation' => 'OR',
            array(
                'key'     => '_bth_cbt_question_type',
                'value'   => sanitize_text_field($filters['question_type']),
                'compare' => '=',
            ),
            array(
                'key'     => '_bth_cbt_question_type',
                'compare' => 'NOT EXISTS',
            ),
        );
    }

    $args = array(
        'post_type'              => 'bth_question',
        'post_status'            => 'publish',
        'posts_per_page'         => $count,
        'orderby'                => 'rand',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
        'meta_query'             => $meta_query,
    );

    if (! empty($filters['topic_id']) && 'all' !== $filters['topic_id']) {
        $args['tax_query'] = array(
            array(
                'taxonomy' => 'bth_topic',
                'field'    => 'term_id',
                'terms'    => absint($filters['topic_id']),
            ),
        );
    }

    return get_posts($args);
}

/**
 * Build a study (past-questions) session using filtered questions.
 * Reuses the student exam session format so answering/scoring work unchanged.
 *
 * @param array $filters  Study filters.
 * @param int   $count    Question count.
 * @return array|false Session array or false.
 */
function bth_cbt_start_study_session($filters = array(), $count = 40)
{
    $subject_id = ! empty($filters['subject_id']) ? absint($filters['subject_id']) : 0;
    $category_id = ! empty($filters['category_id']) ? absint($filters['category_id']) : 0;

    $questions = bth_cbt_get_study_questions($filters, $count);

    if (empty($questions)) {
        return false;
    }

    $question_ids = wp_list_pluck($questions, 'ID');
    $total = count($question_ids);

    $subject = $subject_id ? get_post($subject_id) : null;
    $subject_name = $subject ? $subject->post_title : 'Past Questions';

    $question_subjects = array_fill_keys($question_ids, $subject_id);
    $subject_names = $subject_id ? array($subject_id => $subject_name) : array();
    $subject_question_counts = $subject_id ? array($subject_id => $total) : array();

    $category = $category_id ? get_term($category_id, 'bth_exam_category') : null;
    $category_name = ($category && ! is_wp_error($category)) ? $category->name : 'Past Questions';

    $duration = max(10 * MINUTE_IN_SECONDS, $total * MINUTE_IN_SECONDS);

    $session = array(
        'exam_id'                => 0,
        'category_id'            => $category_id,
        'category_name'          => $category_name,
        'practice_mode'          => 'study',
        'study_filters'          => $filters,
        'subject_ids'            => $subject_id ? array($subject_id) : array(),
        'subject_names'          => $subject_names,
        'subject_question_counts' => $subject_question_counts,
        'questions_per_subject'  => $total,
        'question_ids'           => $question_ids,
        'question_subjects'      => $question_subjects,
        'answers'                => array(),
        'started_at'             => time(),
        'expires_at'             => time() + $duration,
        'status'                 => 'in_progress',
    );

    if (function_exists('bth_cbt_save_student_exam_session')) {
        bth_cbt_save_student_exam_session($session);
    } else {
        set_transient('bth_cbt_student_exam_' . get_current_user_id(), $session, 2 * DAY_IN_SECONDS);
    }

    if (function_exists('bth_cbt_clear_student_exam_result')) {
        bth_cbt_clear_student_exam_result();
    }

    return $session;
}

/**
 * [bth_cbt_study] shortcode — "Study Past Questions" launcher.
 */
function bth_cbt_study_shortcode()
{
    ob_start();

    if (! is_user_logged_in()) {
        echo '<div class="bth-cbt-message"><h3>Login Required</h3><p>Please log in to study past questions.</p></div>';
        return ob_get_clean();
    }

    if (function_exists('bth_cbt_get_student_exam_session')) {
        $active_session = bth_cbt_get_student_exam_session();
        if (is_array($active_session) && 'in_progress' === ($active_session['status'] ?? '')) {
            echo '<div class="bth-cbt-message" style="text-align:center;padding:30px;"><h3>Examination in Progress</h3><p>You have an active study session running.</p><p><a class="button" href="' . esc_url(home_url('/examinations/')) . '" style="display:inline-block;background:#d98063;color:#fff;padding:12px 28px;border-radius:10px;text-decoration:none;">Continue Study</a></p></div>';
            return ob_get_clean();
        }
    }

    $has_full_access = bth_cbt_user_has_full_study_access();
    $free_limit = bth_cbt_get_free_year_limit();

    $categories = function_exists('bth_cbt_get_student_exam_categories')
        ? bth_cbt_get_student_exam_categories()
        : get_terms(array('taxonomy' => 'bth_exam_category', 'hide_empty' => false));
    if (is_wp_error($categories)) {
        $categories = array();
    }

    $subjects = get_posts(array(
        'post_type'      => 'bth_subject',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ));

    $all_years = bth_cbt_get_available_years();
    $visible_years = $has_full_access ? $all_years : array_slice($all_years, 0, $free_limit);

    $topics = bth_cbt_get_study_topics();

    $question_types = array(
        'all'       => 'All Types',
        'objective' => 'Objective',
        'theory'    => 'Theory',
        'practical' => 'Practical',
    );

?>
    <style>
        .bth-cbt-study-wrap {
            max-width: 640px;
            margin: 0 auto;
            font-family: inherit;
        }

        .bth-cbt-study-hero {
            background: #fff5f0;
            border: 1px solid #fde4d7;
            border-radius: 18px;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
        }

        .bth-cbt-study-hero h2 {
            margin: 0 0 6px;
            font-size: 26px;
            color: #1a1a1a;
        }

        .bth-cbt-study-hero p {
            margin: 0;
            color: #6b6b6b;
            font-size: 15px;
        }

        .bth-cbt-study-icon {
            width: 54px;
            height: 54px;
            border-radius: 50%;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            flex-shrink: 0;
            margin-left: 16px;
        }

        .bth-cbt-study-banner {
            background: #fff5f0;
            border: 1px solid #fde4d7;
            border-radius: 14px;
            padding: 16px 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .bth-cbt-study-banner .pill {
            background: #fff;
            border: 1px solid #f3c9b3;
            color: #b94a1f;
            font-size: 13px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 999px;
            white-space: nowrap;
        }

        .bth-cbt-study-banner p {
            margin: 8px 0 0;
            color: #b94a1f;
            font-size: 14px;
            line-height: 1.45;
        }

        .bth-cbt-study-banner a {
            color: #b94a1f;
            font-weight: 600;
            text-decoration: underline;
        }

        .bth-cbt-study-banner.active {
            background: #eefbf2;
            border-color: #cdeed8;
        }

        .bth-cbt-study-banner.active .pill {
            color: #1f7a3d;
            border-color: #bfe5c9;
            background: #fff;
        }

        .bth-cbt-study-banner.active p {
            color: #1f7a3d;
        }

        .bth-cbt-field {
            margin-bottom: 18px;
        }

        .bth-cbt-field label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #222;
            font-size: 15px;
        }

        .bth-cbt-field select {
            width: 100%;
            padding: 14px 16px;
            border: 1.5px solid #d8d8d8;
            border-radius: 12px;
            background: #fff;
            font-size: 16px;
            appearance: none;
            background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23777' stroke-width='2'><polyline points='6 9 12 15 18 9'/></svg>");
            background-repeat: no-repeat;
            background-position: right 16px center;
        }

        .bth-cbt-field select:focus {
            outline: none;
            border-color: #e08a5b;
        }

        .bth-cbt-start-study {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 14px;
            background: #d98063;
            color: #fff;
            font-size: 17px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 8px;
            transition: background .2s;
        }

        .bth-cbt-start-study:hover {
            background: #c96d50;
        }

        .bth-cbt-study-error {
            background: #fff0f0;
            border: 1px solid #f5c2c2;
            color: #a33;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 16px;
            font-size: 14px;
        }
    </style>

    <div class="bth-cbt-study-wrap">
        <div class="bth-cbt-study-hero">
            <div>
                <h2>Study Past Questions</h2>
                <p>Get all exam questions from 1978 till date</p>
            </div>
            <div class="bth-cbt-study-icon">&#9201;</div>
        </div>

        <?php if ($has_full_access) : ?>
            <div class="bth-cbt-study-banner active">
                <div>
                    <span class="pill">Activated</span>
                    <p>You have full access to all past questions from 1978 till date.</p>
                </div>
            </div>
        <?php else : ?>
            <div class="bth-cbt-study-banner">
                <div>
                    <span class="pill">Not Activated</span>
                    <p>You are limited to only <?php echo esc_html($free_limit); ?> most recent years of past questions. <a href="<?php echo esc_url(home_url('/subscribe/')); ?>">Activate your subscription</a> to unlock all years from 1978 till date.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php if (! empty($_GET['study_error'])) : ?>
            <div class="bth-cbt-study-error">
                <?php echo esc_html(sanitize_text_field(wp_unslash($_GET['study_error']))); ?>
            </div>
        <?php endif; ?>

        <form method="post" class="bth-cbt-study-form">
            <?php wp_nonce_field('bth_cbt_start_study', 'bth_cbt_start_study_nonce'); ?>
            <input type="hidden" name="bth_cbt_study_action" value="start_study">

            <div class="bth-cbt-field">
                <label for="bth-cbt-subject">Subject</label>
                <select name="subject_id" id="bth-cbt-subject" required>
                    <option value="">Select Subject</option>
                    <?php foreach ($subjects as $subject) : ?>
                        <option value="<?php echo esc_attr($subject->ID); ?>">
                            <?php echo esc_html($subject->post_title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="bth-cbt-field">
                <label for="bth-cbt-exam-type">Examination Type</label>
                <select name="category_id" id="bth-cbt-exam-type">
                    <option value="0">All</option>
                    <?php foreach ($categories as $category) : ?>
                        <option value="<?php echo esc_attr($category->term_id); ?>">
                            <?php echo esc_html($category->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="bth-cbt-field">
                <label for="bth-cbt-year">Examination Year</label>
                <select name="year" id="bth-cbt-year">
                    <option value="all">All</option>
                    <?php foreach ($visible_years as $year) : ?>
                        <option value="<?php echo esc_attr($year); ?>">
                            <?php echo esc_html($year); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if (! $has_full_access && count($all_years) > $free_limit) : ?>
                        <option value="" disabled>&#128274; <?php echo esc_html($free_limit); ?>+ years locked</option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="bth-cbt-field">
                <label for="bth-cbt-question-type">Question Type</label>
                <select name="question_type" id="bth-cbt-question-type">
                    <?php foreach ($question_types as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>">
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="bth-cbt-field">
                <label for="bth-cbt-topic">Question Topic</label>
                <select name="topic_id" id="bth-cbt-topic">
                    <option value="all">All</option>
                    <?php foreach ($topics as $topic_id => $topic_name) : ?>
                        <option value="<?php echo esc_attr($topic_id); ?>">
                            <?php echo esc_html($topic_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="bth-cbt-start-study">Start Study</button>
        </form>
    </div>

    <script>
        (function() {
            const subjectEl = document.getElementById('bth-cbt-subject');
            const categoryEl = document.getElementById('bth-cbt-exam-type');
            const yearEl = document.getElementById('bth-cbt-year');
            const topicEl = document.getElementById('bth-cbt-topic');
            if (!subjectEl) return;

            function refresh() {
                const subjectId = subjectEl.value;
                const categoryId = categoryEl.value;
                const params = new URLSearchParams();
                if (subjectId) params.set('subject_id', subjectId);
                if (categoryId) params.set('category_id', categoryId);
                const url = new URL(window.location.href);
                params.forEach((v, k) => url.searchParams.set(k, v));
            }
            subjectEl.addEventListener('change', refresh);
            categoryEl.addEventListener('change', refresh);
        })();
    </script>

<?php

    return ob_get_clean();
}

add_shortcode('bth_cbt_study', 'bth_cbt_study_shortcode');

/**
 * Handle study session start via POST.
 */
function bth_cbt_handle_study_start()
{
    if (
        ! isset($_POST['bth_cbt_study_action'])
        || 'start_study' !== sanitize_text_field(wp_unslash($_POST['bth_cbt_study_action']))
    ) {
        return;
    }

    if (
        ! isset($_POST['bth_cbt_start_study_nonce'])
        || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bth_cbt_start_study_nonce'])), 'bth_cbt_start_study')
    ) {
        return;
    }

    if (! is_user_logged_in()) {
        return;
    }

    $subject_id = isset($_POST['subject_id']) ? absint($_POST['subject_id']) : 0;

    if (! $subject_id) {
        wp_safe_redirect(add_query_arg('study_error', 'Please select a subject.', wp_get_referer()));
        exit;
    }

    $filters = array(
        'subject_id'    => $subject_id,
        'category_id'   => isset($_POST['category_id']) ? absint($_POST['category_id']) : 0,
        'year'          => isset($_POST['year']) ? sanitize_text_field(wp_unslash($_POST['year'])) : 'all',
        'question_type' => isset($_POST['question_type']) ? sanitize_text_field(wp_unslash($_POST['question_type'])) : 'all',
        'topic_id'      => isset($_POST['topic_id']) ? sanitize_text_field(wp_unslash($_POST['topic_id'])) : 'all',
    );

    if (! bth_cbt_user_has_full_study_access()) {
        $all_years = bth_cbt_get_available_years(
            array(
                'subject_id'  => $filters['subject_id'],
                'category_id' => $filters['category_id'],
            )
        );
        $allowed_years = array_slice($all_years, 0, bth_cbt_get_free_year_limit());

        if ('all' !== $filters['year']) {
            $requested_year = absint($filters['year']);
            if (! in_array($requested_year, $allowed_years, true)) {
                wp_safe_redirect(add_query_arg('study_error', 'That year is locked. Subscribe to unlock all past questions.', wp_get_referer()));
                exit;
            }
        } else {
            $filters['allowed_years'] = $allowed_years;
        }
    }

    $session = bth_cbt_start_study_session($filters, 40);

    if (! $session) {
        wp_safe_redirect(add_query_arg('study_error', 'No approved questions match your selection. Try a different subject or filters.', wp_get_referer()));
        exit;
    }

    $redirect = add_query_arg('bth_exam_started', '1', home_url('/examinations/'));
    wp_safe_redirect($redirect);
    exit;
}

add_action('template_redirect', 'bth_cbt_handle_study_start');
