<?php

if (! defined('ABSPATH')) {
    exit;
}


/**
 * Register Question post type.
 */
function bth_cbt_register_questions()
{

    register_post_type(
        'bth_question',
        array(
            'labels' => array(
                'name'          => 'Question Bank',
                'singular_name' => 'Question',
                'add_new'       => 'Add Question',
                'add_new_item'  => 'Add New Question',
                'edit_item'     => 'Edit Question',
                'new_item'      => 'New Question',
                'view_item'     => 'View Question',
                'search_items'  => 'Search Questions',
                'not_found'     => 'No questions found',
            ),
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'menu_icon'    => 'dashicons-editor-help',
            'supports'     => array('editor'),
        )
    );
}

add_action('init', 'bth_cbt_register_questions');


/**
 * Generate an internal post title from the question text.
 */
function bth_cbt_generate_question_title($data, $postarr)
{

    if (
        isset($data['post_type']) &&
        'bth_question' === $data['post_type']
    ) {

        $question_text = wp_strip_all_tags(
            $data['post_content']
        );

        $question_text = trim(
            preg_replace(
                '/\s+/',
                ' ',
                $question_text
            )
        );

        if (! empty($question_text)) {

            $data['post_title'] = wp_trim_words(
                $question_text,
                12,
                '...'
            );
        } else {

            $data['post_title'] = 'Question';
        }
    }

    return $data;
}

add_filter(
    'wp_insert_post_data',
    'bth_cbt_generate_question_title',
    10,
    2
);


/**
 * Add question details meta box.
 */
function bth_cbt_add_question_meta_box()
{

    add_meta_box(
        'bth_cbt_question_details',
        'Question Details',
        'bth_cbt_question_details_callback',
        'bth_question',
        'normal',
        'high'
    );
}

add_action(
    'add_meta_boxes',
    'bth_cbt_add_question_meta_box'
);


/**
 * Display question details.
 */
function bth_cbt_question_details_callback($post)
{

    wp_nonce_field(
        'bth_cbt_save_question',
        'bth_cbt_question_nonce'
    );

    $exam_id = get_post_meta(
        $post->ID,
        '_bth_cbt_exam',
        true
    );

    $subject_id = get_post_meta(
        $post->ID,
        '_bth_cbt_subject',
        true
    );

    $option_a = get_post_meta(
        $post->ID,
        '_bth_cbt_option_a',
        true
    );

    $option_b = get_post_meta(
        $post->ID,
        '_bth_cbt_option_b',
        true
    );

    $option_c = get_post_meta(
        $post->ID,
        '_bth_cbt_option_c',
        true
    );

    $option_d = get_post_meta(
        $post->ID,
        '_bth_cbt_option_d',
        true
    );

    $option_e = get_post_meta(
        $post->ID,
        '_bth_cbt_option_e',
        true
    );

    $correct_answer = get_post_meta(
        $post->ID,
        '_bth_cbt_correct_answer',
        true
    );

    $year = get_post_meta(
        $post->ID,
        '_bth_cbt_year',
        true
    );

    $question_type = get_post_meta(
        $post->ID,
        '_bth_cbt_question_type',
        true
    );

    if (empty($question_type)) {
        $question_type = 'objective';
    }

    $explanation = get_post_meta(
        $post->ID,
        '_bth_cbt_explanation',
        true
    );

    $examinations = get_posts(
        array(
            'post_type'      => 'bth_examination',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );

    $subjects = get_posts(
        array(
            'post_type'      => 'bth_subject',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );

?>

    <p>
        <label for="bth_cbt_exam"><strong>Source Examination (Optional)</strong></label>
    </p>

    <select name="bth_cbt_exam" id="bth_cbt_exam" style="width:100%;max-width:500px;">
        <option value="">General Practice / Not Exam-Specific</option>
        <?php foreach ($examinations as $examination) : ?>
            <option value="<?php echo esc_attr($examination->ID); ?>" <?php selected($exam_id, $examination->ID); ?>>
                <?php echo esc_html($examination->post_title); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <p class="description">Optional. Select an examination if this question came from a specific examination paper.</p>

    <hr>


    <p>
        <label for="bth_cbt_subject"><strong>Subject *</strong></label>
    </p>

    <select name="bth_cbt_subject" id="bth_cbt_subject" required style="width:100%;max-width:500px;">
        <option value="">Select Subject</option>
        <?php foreach ($subjects as $subject) : ?>
            <option value="<?php echo esc_attr($subject->ID); ?>" <?php selected($subject_id, $subject->ID); ?>>
                <?php echo esc_html($subject->post_title); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <p class="description">Choose from the central subject library. Subjects are not restricted to one examination.</p>

    <hr>

    <p>
        <strong>Answer Options</strong>
    </p>

    <p>
        <label for="bth_cbt_option_a">Option A *</label>

        <input
            type="text"
            name="bth_cbt_option_a"
            id="bth_cbt_option_a"
            value="<?php echo esc_attr($option_a); ?>"
            required
            style="width:100%;">
    </p>

    <p>
        <label for="bth_cbt_option_b">Option B *</label>

        <input
            type="text"
            name="bth_cbt_option_b"
            id="bth_cbt_option_b"
            value="<?php echo esc_attr($option_b); ?>"
            required
            style="width:100%;">
    </p>

    <p>
        <label for="bth_cbt_option_c">Option C *</label>

        <input
            type="text"
            name="bth_cbt_option_c"
            id="bth_cbt_option_c"
            value="<?php echo esc_attr($option_c); ?>"
            required
            style="width:100%;">
    </p>

    <p>
        <label for="bth_cbt_option_d">Option D *</label>

        <input
            type="text"
            name="bth_cbt_option_d"
            id="bth_cbt_option_d"
            value="<?php echo esc_attr($option_d); ?>"
            required
            style="width:100%;">
    </p>

    <p>
        <label for="bth_cbt_option_e">Option E (optional)</label>

        <input
            type="text"
            name="bth_cbt_option_e"
            id="bth_cbt_option_e"
            value="<?php echo esc_attr($option_e); ?>"
            style="width:100%;">
    </p>

    <hr>

    <p>
        <strong>Correct Answer *</strong>
    </p>

    <?php foreach (array('A', 'B', 'C', 'D', 'E') as $answer) : ?>

        <label style="margin-right:20px;">

            <input
                type="radio"
                name="bth_cbt_correct_answer"
                value="<?php echo esc_attr($answer); ?>"
                <?php checked($correct_answer, $answer); ?>
                required>

            <?php echo esc_html($answer); ?>

        </label>

    <?php endforeach; ?>

    <hr>

    <p>
        <label for="bth_cbt_year">
            <strong>Examination Year</strong>
        </label>
    </p>

    <input
        type="number"
        name="bth_cbt_year"
        id="bth_cbt_year"
        value="<?php echo esc_attr($year); ?>"
        min="1900"
        max="2100">

    <p>
        <em>Optional. Leave blank if the examination year is unknown.</em>
    </p>

    <hr>

    <p>
        <label for="bth_cbt_question_type">
            <strong>Question Type</strong>
        </label>
    </p>

    <select
        name="bth_cbt_question_type"
        id="bth_cbt_question_type"
        style="width:100%;">
        <?php foreach (array('objective' => 'Objective', 'theory' => 'Theory', 'practical' => 'Practical') as $value => $label) : ?>
            <option value="<?php echo esc_attr($value); ?>" <?php selected($question_type, $value); ?>>
                <?php echo esc_html($label); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <hr>

    <p>
        <label for="bth_cbt_explanation">
            <strong>Answer Explanation</strong>
        </label>
    </p>

    <textarea
        name="bth_cbt_explanation"
        id="bth_cbt_explanation"
        rows="5"
        style="width:100%;"><?php echo esc_textarea($explanation); ?></textarea>

    <p>
        <em>Optional. Explanations are useful for practice and revision modes.</em>
    </p>

<?php

}


/**
 * Save question details.
 */
function bth_cbt_save_question_details($post_id)
{

    if (
        ! isset($_POST['bth_cbt_question_nonce']) ||
        ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash($_POST['bth_cbt_question_nonce'])
            ),
            'bth_cbt_save_question'
        )
    ) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if ('bth_question' !== get_post_type($post_id)) {
        return;
    }

    if (! current_user_can('edit_post', $post_id)) {
        return;
    }

    if (! isset($_POST['bth_cbt_subject'])) {
        return;
    }

    $exam_id = isset($_POST['bth_cbt_exam'])
        ? absint(wp_unslash($_POST['bth_cbt_exam']))
        : 0;

    $subject_id = absint(wp_unslash($_POST['bth_cbt_subject']));

    $subject = get_post($subject_id);

    if (! $subject || 'bth_subject' !== $subject->post_type || 'publish' !== $subject->post_status) {
        return;
    }

    if ($exam_id) {
        $exam = get_post($exam_id);
        if (! $exam || 'bth_examination' !== $exam->post_type || 'publish' !== $exam->post_status) {
            $exam_id = 0;
        }
    }

    if ($exam_id) {
        update_post_meta($post_id, '_bth_cbt_exam', $exam_id);
    } else {
        delete_post_meta($post_id, '_bth_cbt_exam');
    }

    update_post_meta(
        $post_id,
        '_bth_cbt_subject',
        $subject_id
    );

    $fields = array(
        'bth_cbt_option_a' => '_bth_cbt_option_a',
        'bth_cbt_option_b' => '_bth_cbt_option_b',
        'bth_cbt_option_c' => '_bth_cbt_option_c',
        'bth_cbt_option_d' => '_bth_cbt_option_d',
        'bth_cbt_option_e' => '_bth_cbt_option_e',
    );

    foreach ($fields as $field => $meta_key) {

        if (! isset($_POST[$field])) {
            continue;
        }

        $value = sanitize_text_field(
            wp_unslash($_POST[$field])
        );

        update_post_meta(
            $post_id,
            $meta_key,
            $value
        );
    }

    if (isset($_POST['bth_cbt_year'])) {

        $year = absint(
            wp_unslash($_POST['bth_cbt_year'])
        );

        if ($year >= 1900 && $year <= 2100) {

            update_post_meta(
                $post_id,
                '_bth_cbt_year',
                $year
            );
        } else {

            update_post_meta(
                $post_id,
                '_bth_cbt_year',
                ''
            );
        }
    }

    if (isset($_POST['bth_cbt_question_type'])) {

        $question_type = sanitize_text_field(
            wp_unslash($_POST['bth_cbt_question_type'])
        );

        if (in_array($question_type, array('objective', 'theory', 'practical'), true)) {

            update_post_meta(
                $post_id,
                '_bth_cbt_question_type',
                $question_type
            );
        }
    }

    if (isset($_POST['bth_cbt_explanation'])) {

        $explanation = sanitize_textarea_field(
            wp_unslash($_POST['bth_cbt_explanation'])
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_explanation',
            $explanation
        );
    }

    if (isset($_POST['bth_cbt_correct_answer'])) {

        $answer = sanitize_text_field(
            wp_unslash($_POST['bth_cbt_correct_answer'])
        );

        if (in_array($answer, array('A', 'B', 'C', 'D', 'E'), true)) {

            update_post_meta(
                $post_id,
                '_bth_cbt_correct_answer',
                $answer
            );
        }
    }
}

add_action(
    'save_post',
    'bth_cbt_save_question_details'
);


/**
 * Add Question Review Status meta box.
 */
function bth_cbt_add_review_status_meta_box()
{

    add_meta_box(
        'bth_cbt_review_status',
        'Question Review Status',
        'bth_cbt_review_status_callback',
        'bth_question',
        'side',
        'high'
    );
}

add_action(
    'add_meta_boxes',
    'bth_cbt_add_review_status_meta_box'
);


/**
 * Display Question Review Status.
 */
function bth_cbt_review_status_callback($post)
{

    wp_nonce_field(
        'bth_cbt_save_review_status',
        'bth_cbt_review_status_nonce'
    );

    $status = get_post_meta(
        $post->ID,
        '_bth_cbt_review_status',
        true
    );

    if (empty($status)) {
        $status = 'pending';
    }

?>

    <p>
        <label for="bth_cbt_review_status">
            <strong>Review Status</strong>
        </label>
    </p>

    <select
        name="bth_cbt_review_status"
        id="bth_cbt_review_status"
        style="width:100%;">

        <option
            value="pending"
            <?php selected($status, 'pending'); ?>>
            Pending Review
        </option>

        <option
            value="approved"
            <?php selected($status, 'approved'); ?>>
            Approved
        </option>

        <option
            value="correction"
            <?php selected($status, 'correction'); ?>>
            Needs Correction
        </option>

    </select>

    <p class="description">
        Only approved questions will be available for student practice.
    </p>

<?php

}


/**
 * Save Question Review Status.
 */
function bth_cbt_save_review_status($post_id)
{

    if (
        ! isset($_POST['bth_cbt_review_status_nonce']) ||
        ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash($_POST['bth_cbt_review_status_nonce'])
            ),
            'bth_cbt_save_review_status'
        )
    ) {
        return;
    }

    if (
        defined('DOING_AUTOSAVE') &&
        DOING_AUTOSAVE
    ) {
        return;
    }

    if ('bth_question' !== get_post_type($post_id)) {
        return;
    }

    if (! current_user_can('edit_post', $post_id)) {
        return;
    }

    $status = isset($_POST['bth_cbt_review_status'])
        ? sanitize_text_field(
            wp_unslash($_POST['bth_cbt_review_status'])
        )
        : 'pending';

    $allowed_statuses = array(
        'pending',
        'approved',
        'correction',
    );

    if (! in_array($status, $allowed_statuses, true)) {
        $status = 'pending';
    }

    update_post_meta(
        $post_id,
        '_bth_cbt_review_status',
        $status
    );
}

add_action(
    'save_post',
    'bth_cbt_save_review_status'
);


/**
 * Add custom columns to the Question Bank.
 */
function bth_cbt_question_bank_columns($columns)
{

    $new_columns = array();

    $new_columns['cb'] = isset($columns['cb'])
        ? $columns['cb']
        : '';

    $new_columns['title'] = 'Question';

    $new_columns['bth_exam'] = 'Examination';

    $new_columns['bth_subject'] = 'Subject';

    $new_columns['bth_year'] = 'Year';

    $new_columns['bth_correct_answer'] = 'Correct Answer';

    $new_columns['bth_review_status'] = 'Review Status';

    $new_columns['date'] = 'Date Added';

    return $new_columns;
}

add_filter(
    'manage_bth_question_posts_columns',
    'bth_cbt_question_bank_columns'
);


/**
 * Display custom Question Bank column values.
 */
function bth_cbt_question_bank_column_content($column, $post_id)
{

    switch ($column) {

        case 'bth_exam':

            $exam_id = get_post_meta(
                $post_id,
                '_bth_cbt_exam',
                true
            );

            if ($exam_id) {

                $exam = get_post($exam_id);

                if ($exam) {
                    echo esc_html($exam->post_title);
                }
            } else {

                echo '<span style="color:#999;">Not assigned</span>';
            }

            break;


        case 'bth_subject':

            $subject_id = get_post_meta(
                $post_id,
                '_bth_cbt_subject',
                true
            );

            if ($subject_id) {

                $subject = get_post($subject_id);

                if ($subject) {
                    echo esc_html($subject->post_title);
                }
            } else {

                echo '<span style="color:#999;">Not assigned</span>';
            }

            break;


        case 'bth_year':

            $year = get_post_meta(
                $post_id,
                '_bth_cbt_year',
                true
            );

            echo $year
                ? esc_html($year)
                : '<span style="color:#999;">Unknown</span>';

            break;


        case 'bth_correct_answer':

            $answer = get_post_meta(
                $post_id,
                '_bth_cbt_correct_answer',
                true
            );

            if ($answer) {

                echo '<strong>' . esc_html($answer) . '</strong>';
            } else {

                echo '<span style="color:#d63638;">Not set</span>';
            }

            break;


        case 'bth_review_status':

            $status = get_post_meta(
                $post_id,
                '_bth_cbt_review_status',
                true
            );

            if (empty($status)) {
                $status = 'pending';
            }

            switch ($status) {

                case 'approved':

                    echo '<span style="color:#008a20;font-weight:600;">Approved</span>';

                    break;


                case 'correction':

                    echo '<span style="color:#d63638;font-weight:600;">Needs Correction</span>';

                    break;


                default:

                    echo '<span style="color:#dba617;font-weight:600;">Pending Review</span>';

                    break;
            }

            break;
    }
}

add_action(
    'manage_bth_question_posts_custom_column',
    'bth_cbt_question_bank_column_content',
    10,
    2
);


/**
 * Make Question Bank columns sortable.
 */
function bth_cbt_question_bank_sortable_columns($columns)
{

    $columns['bth_year'] = 'bth_year';

    $columns['bth_exam'] = 'bth_exam';

    $columns['bth_subject'] = 'bth_subject';

    return $columns;
}

add_filter(
    'manage_edit-bth_question_sortable_columns',
    'bth_cbt_question_bank_sortable_columns'
);


/**
 * Add Examination, Subject, Year, and Review Status filters.
 */
function bth_cbt_question_bank_filters()
{

    global $typenow;

    if ('bth_question' !== $typenow) {
        return;
    }

    $selected_exam = isset($_GET['bth_filter_exam'])
        ? absint($_GET['bth_filter_exam'])
        : 0;

    $selected_subject = isset($_GET['bth_filter_subject'])
        ? absint($_GET['bth_filter_subject'])
        : 0;

    $selected_year = isset($_GET['bth_filter_year'])
        ? absint($_GET['bth_filter_year'])
        : 0;

    $selected_status = isset($_GET['bth_filter_status'])
        ? sanitize_text_field(wp_unslash($_GET['bth_filter_status']))
        : '';


    /**
     * Examination filter.
     */
    $examinations = get_posts(
        array(
            'post_type'      => 'bth_examination',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );

?>

    <select name="bth_filter_exam">

        <option value="">All Examinations</option>

        <?php foreach ($examinations as $exam) : ?>

            <option
                value="<?php echo esc_attr($exam->ID); ?>"
                <?php selected($selected_exam, $exam->ID); ?>>

                <?php echo esc_html($exam->post_title); ?>

            </option>

        <?php endforeach; ?>

    </select>


    <?php

    /**
     * Subject filter.
     */
    $subjects = get_posts(
        array(
            'post_type'      => 'bth_subject',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );

    ?>

    <select name="bth_filter_subject">

        <option value="">All Subjects</option>

        <?php foreach ($subjects as $subject) : ?>

            <option
                value="<?php echo esc_attr($subject->ID); ?>"
                <?php selected($selected_subject, $subject->ID); ?>>
                <?php echo esc_html($subject->post_title); ?>
            </option>

        <?php endforeach; ?>

    </select>


    <?php

    /**
     * Year filter.
     */
    $question_ids = get_posts(
        array(
            'post_type'      => 'bth_question',
            'post_status'    => array('publish', 'draft', 'pending'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
        )
    );

    $years = array();

    foreach ($question_ids as $question_id) {

        $year = get_post_meta(
            $question_id,
            '_bth_cbt_year',
            true
        );

        if ($year && is_numeric($year)) {
            $years[] = absint($year);
        }
    }

    $years = array_unique($years);

    rsort($years);

    ?>

    <select name="bth_filter_year">

        <option value="">All Years</option>

        <?php foreach ($years as $year) : ?>

            <option
                value="<?php echo esc_attr($year); ?>"
                <?php selected($selected_year, $year); ?>>

                <?php echo esc_html($year); ?>

            </option>

        <?php endforeach; ?>

    </select>


    <?php

    /**
     * Review Status filter.
     */
    ?>

    <select name="bth_filter_status">

        <option value="">All Review Statuses</option>

        <option
            value="pending"
            <?php selected($selected_status, 'pending'); ?>>
            Pending Review
        </option>

        <option
            value="approved"
            <?php selected($selected_status, 'approved'); ?>>
            Approved
        </option>

        <option
            value="correction"
            <?php selected($selected_status, 'correction'); ?>>
            Needs Correction
        </option>

    </select>

<?php

}

add_action(
    'restrict_manage_posts',
    'bth_cbt_question_bank_filters'
);


/**
 * Apply Question Bank filters.
 */
function bth_cbt_question_bank_apply_filters($query)
{

    if (
        ! is_admin() ||
        ! $query->is_main_query() ||
        'bth_question' !== $query->get('post_type')
    ) {
        return;
    }

    $meta_query = $query->get('meta_query');

    if (! is_array($meta_query)) {
        $meta_query = array();
    }


    /**
     * Filter by examination.
     */
    if (! empty($_GET['bth_filter_exam'])) {

        $exam_id = absint(
            $_GET['bth_filter_exam']
        );

        $meta_query[] = array(
            'key'     => '_bth_cbt_exam',
            'value'   => $exam_id,
            'compare' => '=',
        );
    }


    /**
     * Filter by subject.
     */
    if (! empty($_GET['bth_filter_subject'])) {

        $subject_id = absint(
            $_GET['bth_filter_subject']
        );

        $meta_query[] = array(
            'key'     => '_bth_cbt_subject',
            'value'   => $subject_id,
            'compare' => '=',
        );
    }


    /**
     * Filter by examination year.
     */
    if (! empty($_GET['bth_filter_year'])) {

        $year = absint(
            $_GET['bth_filter_year']
        );

        $meta_query[] = array(
            'key'     => '_bth_cbt_year',
            'value'   => $year,
            'compare' => '=',
        );
    }


    /**
     * Filter by Question Review Status.
     */
    if (isset($_GET['bth_filter_status'])) {

        $status = sanitize_text_field(
            wp_unslash($_GET['bth_filter_status'])
        );

        $allowed_statuses = array(
            'pending',
            'approved',
            'correction',
        );

        if (in_array($status, $allowed_statuses, true)) {

            if ('pending' === $status) {

                /*
                 * Pending includes questions without
                 * a saved review status.
                 */
                $meta_query[] = array(
                    'relation' => 'OR',

                    array(
                        'key'     => '_bth_cbt_review_status',
                        'value'   => 'pending',
                        'compare' => '=',
                    ),

                    array(
                        'key'     => '_bth_cbt_review_status',
                        'compare' => 'NOT EXISTS',
                    ),
                );
            } else {

                $meta_query[] = array(
                    'key'     => '_bth_cbt_review_status',
                    'value'   => $status,
                    'compare' => '=',
                );
            }
        }
    }


    /**
     * Apply all filters together.
     */
    if (! empty($meta_query)) {

        $query->set(
            'meta_query',
            $meta_query
        );
    }
}

add_action(
    'pre_get_posts',
    'bth_cbt_question_bank_apply_filters'
);
