<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Register Question Review Dashboard submenu. */
function bth_cbt_register_question_review_dashboard() {
    add_submenu_page(
        'bth-cbt-manager',
        'Question Review',
        'Question Review',
        'manage_options',
        'bth-cbt-question-review',
        'bth_cbt_question_review_dashboard_page'
    );
}
add_action( 'admin_menu', 'bth_cbt_register_question_review_dashboard', 20 );

/** Get question review status. */
function bth_cbt_get_question_review_status( $question_id ) {
    $status = get_post_meta( $question_id, '_bth_cbt_review_status', true );
    return $status ? $status : 'pending';
}

/** Count questions by review status, including questions without status metadata. */
function bth_cbt_count_questions_by_review_status( $status ) {
    $args = array(
        'post_type'      => 'bth_question',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'no_found_rows'  => false,
        'meta_query'     => array(
            array(
                'key'     => '_bth_cbt_review_status',
                'value'   => $status,
                'compare' => '=',
            ),
        ),
    );
    $query = new WP_Query( $args );
    return (int) $query->found_posts;
}

/** Count questions with no review status. */
function bth_cbt_count_unreviewed_questions() {
    $query = new WP_Query(
        array(
            'post_type'      => 'bth_question',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => array(
                array(
                    'key'     => '_bth_cbt_review_status',
                    'compare' => 'NOT EXISTS',
                ),
            ),
        )
    );
    return (int) $query->found_posts;
}

/** Handle question review actions. */
function bth_cbt_handle_question_review_action() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to review questions.' );
    }

    check_admin_referer( 'bth_cbt_review_question', 'bth_cbt_review_nonce' );

    $question_id = isset( $_POST['question_id'] ) ? absint( $_POST['question_id'] ) : 0;
    $review_action = isset( $_POST['review_action'] ) ? sanitize_key( wp_unslash( $_POST['review_action'] ) ) : '';

    if ( ! $question_id || 'bth_question' !== get_post_type( $question_id ) ) {
        wp_die( 'Invalid question.' );
    }

    if ( ! in_array( $review_action, array( 'approved', 'correction', 'pending' ), true ) ) {
        wp_die( 'Invalid review action.' );
    }

    update_post_meta( $question_id, '_bth_cbt_review_status', $review_action );

    $redirect_args = array(
        'page'    => 'bth-cbt-question-review',
        'updated' => $review_action,
    );
    if ( isset( $_POST['return_status'] ) ) {
        $redirect_args['review_status'] = sanitize_key( wp_unslash( $_POST['return_status'] ) );
    }
    if ( isset( $_POST['return_paged'] ) ) {
        $redirect_args['paged'] = max( 1, absint( $_POST['return_paged'] ) );
    }
    if ( isset( $_POST['return_subject'] ) ) {
        $redirect_args['subject_id'] = absint( $_POST['return_subject'] );
    }

    wp_safe_redirect( add_query_arg( $redirect_args, admin_url( 'admin.php' ) ) );
    exit;
}
add_action( 'admin_post_bth_cbt_review_question', 'bth_cbt_handle_question_review_action' );

/** Display rich question content safely. */
function bth_cbt_review_dashboard_render_content( $rich_content, $fallback_content ) {
    $content = is_string( $rich_content ) && '' !== trim( $rich_content ) ? $rich_content : $fallback_content;
    echo wp_kses_post( wpautop( $content ) );
}

/** Display the Question Review Dashboard. */
function bth_cbt_question_review_dashboard_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $pending_count    = bth_cbt_count_questions_by_review_status( 'pending' ) + bth_cbt_count_unreviewed_questions();
    $approved_count   = bth_cbt_count_questions_by_review_status( 'approved' );
    $correction_count = bth_cbt_count_questions_by_review_status( 'correction' );

    $filter_status = isset( $_GET['review_status'] ) ? sanitize_key( wp_unslash( $_GET['review_status'] ) ) : 'pending';
    $allowed_statuses = array( 'pending', 'approved', 'correction', 'all' );
    if ( ! in_array( $filter_status, $allowed_statuses, true ) ) {
        $filter_status = 'pending';
    }

    $subject_id = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : 0;
    $paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
    $meta_query = array();

    if ( 'pending' === $filter_status ) {
        $meta_query = array(
            'relation' => 'OR',
            array( 'key' => '_bth_cbt_review_status', 'value' => 'pending', 'compare' => '=' ),
            array( 'key' => '_bth_cbt_review_status', 'compare' => 'NOT EXISTS' ),
        );
    } elseif ( in_array( $filter_status, array( 'approved', 'correction' ), true ) ) {
        $meta_query[] = array( 'key' => '_bth_cbt_review_status', 'value' => $filter_status, 'compare' => '=' );
    }

    if ( $subject_id ) {
        $meta_query[] = array( 'key' => '_bth_cbt_subject', 'value' => $subject_id, 'compare' => '=' );
    }

    $query_args = array(
        'post_type'      => 'bth_question',
        'post_status'    => 'publish',
        'posts_per_page' => 15,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
    );
    if ( ! empty( $meta_query ) ) {
        $query_args['meta_query'] = $meta_query;
    }
    $questions_query = new WP_Query( $query_args );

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
    <div class="wrap bth-cbt-review-dashboard">
        <h1>Question Review Dashboard</h1>
        <p>Review imported and manually created questions. Rich content such as diagrams, tables, and images is displayed where stored. Questions with automatically matched answers should still be checked before approval.</p>

        <?php if ( isset( $_GET['updated'] ) ) : ?>
            <div class="notice notice-success is-dismissible"><p>
                <?php
                $updated = sanitize_key( wp_unslash( $_GET['updated'] ) );
                if ( 'approved' === $updated ) {
                    echo esc_html( 'Question successfully approved.' );
                } elseif ( 'correction' === $updated ) {
                    echo esc_html( 'Question marked for correction.' );
                } elseif ( 'pending' === $updated ) {
                    echo esc_html( 'Question returned to pending review.' );
                }
                ?>
            </p></div>
        <?php endif; ?>

        <style>
            .bth-cbt-review-stats{display:flex;gap:16px;flex-wrap:wrap;margin:22px 0}
            .bth-cbt-review-stat{background:#fff;border:1px solid #dcdcde;border-left:5px solid #dba617;padding:16px 22px;min-width:155px;box-shadow:0 1px 2px rgba(0,0,0,.04)}
            .bth-cbt-review-stat.approved{border-left-color:#00a32a}.bth-cbt-review-stat.correction{border-left-color:#d63638}
            .bth-cbt-review-stat strong{display:block;font-size:28px;line-height:1.3}.bth-cbt-review-stat span{display:block;margin-top:5px}
            .bth-cbt-review-card{background:#fff;border:1px solid #c3c4c7;border-radius:5px;padding:20px;margin:18px 0}
            .bth-cbt-review-card h3{margin:0}.bth-cbt-review-meta{color:#50575e;margin:12px 0}
            .bth-cbt-review-content{font-size:15px;line-height:1.65;overflow-wrap:anywhere}
            .bth-cbt-review-content img{max-width:100%;height:auto}.bth-cbt-review-content table{max-width:100%;border-collapse:collapse;display:block;overflow-x:auto;width:max-content}
            .bth-cbt-review-content th,.bth-cbt-review-content td{border:1px solid #c3c4c7;padding:7px 10px}
            .bth-cbt-review-option{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;margin:8px 0;border:1px solid #dcdcde;border-radius:4px}
            .bth-cbt-review-option.correct{background:#edfaef;border-color:#00a32a}.bth-cbt-review-option-letter{font-weight:700;min-width:25px}
            .bth-cbt-review-badge{display:inline-block;padding:4px 8px;border-radius:3px;background:#f0f0f1;font-size:12px;font-weight:600}
            .bth-cbt-review-badge.approved{background:#edfaef;color:#116329}.bth-cbt-review-badge.correction{background:#fcf0f1;color:#8a2424}.bth-cbt-review-badge.pending{background:#fcf9e8;color:#6b5500}
            .bth-cbt-review-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.bth-cbt-review-source{background:#f6f7f7;padding:10px 12px;margin-top:12px;border-radius:3px}
        </style>

        <div class="bth-cbt-review-stats">
            <div class="bth-cbt-review-stat"><strong><?php echo esc_html( $pending_count ); ?></strong><span>Pending Review</span></div>
            <div class="bth-cbt-review-stat approved"><strong><?php echo esc_html( $approved_count ); ?></strong><span>Approved Questions</span></div>
            <div class="bth-cbt-review-stat correction"><strong><?php echo esc_html( $correction_count ); ?></strong><span>Needs Correction</span></div>
        </div>

        <form method="get" class="bth-cbt-review-filters" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:20px 0;">
            <input type="hidden" name="page" value="bth-cbt-question-review">
            <label for="review_status"><strong>Status:</strong></label>
            <select name="review_status" id="review_status">
                <option value="pending" <?php selected( $filter_status, 'pending' ); ?>>Pending Review</option>
                <option value="approved" <?php selected( $filter_status, 'approved' ); ?>>Approved</option>
                <option value="correction" <?php selected( $filter_status, 'correction' ); ?>>Needs Correction</option>
                <option value="all" <?php selected( $filter_status, 'all' ); ?>>All Questions</option>
            </select>
            <label for="subject_id"><strong>Subject:</strong></label>
            <select name="subject_id" id="subject_id">
                <option value="0">All Subjects</option>
                <?php foreach ( $subjects as $subject ) : ?>
                    <option value="<?php echo esc_attr( $subject->ID ); ?>" <?php selected( $subject_id, $subject->ID ); ?>><?php echo esc_html( $subject->post_title ); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button">Apply Filters</button>
        </form>

        <?php if ( $questions_query->have_posts() ) : ?>
            <?php while ( $questions_query->have_posts() ) : $questions_query->the_post(); ?>
                <?php
                $question_id = get_the_ID();
                $question_html = get_post_meta( $question_id, '_bth_cbt_question_html', true );
                $options_html = get_post_meta( $question_id, '_bth_cbt_options_html', true );
                $question_text = get_the_content();
                $exam_id = get_post_meta( $question_id, '_bth_cbt_exam', true );
                $subject_id_meta = get_post_meta( $question_id, '_bth_cbt_subject', true );
                $year = get_post_meta( $question_id, '_bth_cbt_year', true );
                $correct_answer = strtoupper( get_post_meta( $question_id, '_bth_cbt_correct_answer', true ) );
                $answer_source = get_post_meta( $question_id, '_bth_cbt_answer_source', true );
                $source_document = get_post_meta( $question_id, '_bth_cbt_source_document', true );
                $original_number = get_post_meta( $question_id, '_bth_cbt_original_question_number', true );
                $explanation = get_post_meta( $question_id, '_bth_cbt_explanation', true );
                $status = bth_cbt_get_question_review_status( $question_id );
                $options = array(
                    'A' => get_post_meta( $question_id, '_bth_cbt_option_a', true ),
                    'B' => get_post_meta( $question_id, '_bth_cbt_option_b', true ),
                    'C' => get_post_meta( $question_id, '_bth_cbt_option_c', true ),
                    'D' => get_post_meta( $question_id, '_bth_cbt_option_d', true ),
                    'E' => get_post_meta( $question_id, '_bth_cbt_option_e', true ),
                );
                $exam_name = $exam_id ? get_the_title( $exam_id ) : 'General Practice / Not specified';
                $subject_name = $subject_id_meta ? get_the_title( $subject_id_meta ) : 'Not assigned';
                $edit_link = get_edit_post_link( $question_id, 'raw' );
                $status_label = 'approved' === $status ? 'Approved' : ( 'correction' === $status ? 'Needs Correction' : 'Pending Review' );
                $answer_source_label = 'answer_key' === $answer_source ? 'Automatically matched from answer key' : ( 'inline' === $answer_source ? 'Answer provided in source' : ( $answer_source ? ucwords( str_replace( '_', ' ', $answer_source ) ) : 'Answer source not recorded' ) );
                ?>
                <article class="bth-cbt-review-card">
                    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;">
                        <h3>Question #<?php echo esc_html( $question_id ); ?><?php if ( $original_number ) : ?> <span style="font-weight:normal;color:#646970;">(Source question <?php echo esc_html( $original_number ); ?>)</span><?php endif; ?></h3>
                        <span class="bth-cbt-review-badge <?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_label ); ?></span>
                    </div>
                    <div class="bth-cbt-review-meta"><strong>Subject:</strong> <?php echo esc_html( $subject_name ); ?> &nbsp;|&nbsp; <strong>Source:</strong> <?php echo esc_html( $exam_name ); ?><?php if ( $year ) : ?> &nbsp;|&nbsp; <strong>Year:</strong> <?php echo esc_html( $year ); ?><?php endif; ?></div>
                    <hr>
                    <div class="bth-cbt-review-content"><strong>Question:</strong><?php bth_cbt_review_dashboard_render_content( $question_html, $question_text ); ?></div>
                    <div style="margin-top:18px;">
                        <?php foreach ( $options as $letter => $option ) : ?>
                            <?php $option_content = isset( $options_html[ $letter ] ) && is_string( $options_html[ $letter ] ) && '' !== trim( $options_html[ $letter ] ) ? $options_html[ $letter ] : $option; ?>
                            <div class="bth-cbt-review-option <?php echo ( $correct_answer === $letter ) ? 'correct' : ''; ?>">
                                <span class="bth-cbt-review-option-letter"><?php echo esc_html( $letter ); ?>.</span>
                                <div class="bth-cbt-review-content"><?php bth_cbt_review_dashboard_render_content( $option_content, $option ); ?></div>
                                <?php if ( $correct_answer === $letter ) : ?><strong style="color:#116329;white-space:nowrap;">✓ Correct Answer</strong><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="bth-cbt-review-source">
                        <strong>Answer verification:</strong> <?php echo esc_html( $answer_source_label ); ?>
                        <?php if ( ! in_array( $correct_answer, array( 'A', 'B', 'C', 'D' ), true ) ) : ?>
                            <span style="color:#b32d2e;font-weight:600;"> — No valid answer recorded; review required.</span>
                        <?php elseif ( 'answer_key' === $answer_source ) : ?>
                            <span style="color:#996800;"> — Automatic matching is not the same as human verification.</span>
                        <?php endif; ?>
                        <?php if ( $source_document ) : ?><br><strong>Source document:</strong> <?php echo esc_html( $source_document ); ?><?php endif; ?>
                    </div>
                    <?php if ( $explanation ) : ?>
                        <details style="margin-top:12px;"><summary><strong>View explanation</strong></summary><div class="bth-cbt-review-content" style="margin-top:10px;"><?php echo wp_kses_post( wpautop( $explanation ) ); ?></div></details>
                    <?php endif; ?>
                    <div class="bth-cbt-review-actions">
                        <a href="<?php echo esc_url( $edit_link ); ?>" class="button button-secondary">Edit Question</a>
                        <?php foreach ( array( 'approved' => 'Approve Question', 'correction' => 'Mark for Correction', 'pending' => 'Return to Pending' ) as $action_value => $action_label ) : ?>
                            <?php if ( $status !== $action_value ) : ?>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                    <input type="hidden" name="action" value="bth_cbt_review_question">
                                    <input type="hidden" name="question_id" value="<?php echo esc_attr( $question_id ); ?>">
                                    <input type="hidden" name="review_action" value="<?php echo esc_attr( $action_value ); ?>">
                                    <input type="hidden" name="return_status" value="<?php echo esc_attr( $filter_status ); ?>">
                                    <input type="hidden" name="return_paged" value="<?php echo esc_attr( $paged ); ?>">
                                    <input type="hidden" name="return_subject" value="<?php echo esc_attr( $subject_id ); ?>">
                                    <?php wp_nonce_field( 'bth_cbt_review_question', 'bth_cbt_review_nonce' ); ?>
                                    <button type="submit" class="button <?php echo 'approved' === $action_value ? 'button-primary' : ''; ?>"><?php echo esc_html( $action_label ); ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endwhile; ?>

            <?php
            $pagination = paginate_links(
                array(
                    'base'      => add_query_arg( array( 'paged' => '%#%', 'review_status' => $filter_status, 'subject_id' => $subject_id ), admin_url( 'admin.php' ) ),
                    'format'    => '',
                    'current'   => $paged,
                    'total'     => $questions_query->max_num_pages,
                    'prev_text' => '&laquo; Previous',
                    'next_text' => 'Next &raquo;',
                )
            );
            ?>
            <?php if ( $pagination ) : ?><div class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post( $pagination ); ?></div></div><?php endif; ?>
        <?php else : ?>
            <div class="notice notice-info"><p>No questions found for these filters.</p></div>
        <?php endif; ?>
        <?php wp_reset_postdata(); ?>
    </div>
    <?php
}
