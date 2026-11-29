<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Add question settings meta box.
 */
function bth_cbt_add_question_settings_box() {

    add_meta_box(
        'bth_cbt_question_settings',
        'Question Settings',
        'bth_cbt_question_settings_callback',
        'bth_question',
        'side',
        'default'
    );

}

add_action( 'add_meta_boxes', 'bth_cbt_add_question_settings_box' );


/**
 * Display question settings.
 */
function bth_cbt_question_settings_callback( $post ) {

    wp_nonce_field(
        'bth_cbt_save_settings',
        'bth_cbt_settings_nonce'
    );

    $difficulty = get_post_meta(
        $post->ID,
        '_bth_cbt_difficulty',
        true
    );

    $review_status = get_post_meta(
        $post->ID,
        '_bth_cbt_review_status',
        true
    );

    if ( empty( $difficulty ) ) {
        $difficulty = 'medium';
    }

    if ( empty( $review_status ) ) {
        $review_status = 'pending';
    }

    ?>

    <p>
        <label for="bth_cbt_difficulty">
            <strong>Difficulty</strong>
        </label>
    </p>

    <select
        name="bth_cbt_difficulty"
        id="bth_cbt_difficulty"
        style="width:100%;"
    >

        <option value="easy" <?php selected( $difficulty, 'easy' ); ?>>
            Easy
        </option>

        <option value="medium" <?php selected( $difficulty, 'medium' ); ?>>
            Medium
        </option>

        <option value="hard" <?php selected( $difficulty, 'hard' ); ?>>
            Hard
        </option>

    </select>

    <hr>

    <p>
        <label for="bth_cbt_review_status">
            <strong>Review Status</strong>
        </label>
    </p>

    <select
        name="bth_cbt_review_status"
        id="bth_cbt_review_status"
        style="width:100%;"
    >

        <option value="pending" <?php selected( $review_status, 'pending' ); ?>>
            Pending Review
        </option>

        <option value="approved" <?php selected( $review_status, 'approved' ); ?>>
            Approved
        </option>

        <option value="rejected" <?php selected( $review_status, 'rejected' ); ?>>
            Rejected
        </option>

    </select>

    <?php

}


/**
 * Save question settings.
 */
function bth_cbt_save_question_settings( $post_id ) {

    if (
        ! isset( $_POST['bth_cbt_settings_nonce'] ) ||
        ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash( $_POST['bth_cbt_settings_nonce'] )
            ),
            'bth_cbt_save_settings'
        )
    ) {
        return;
    }

    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    if ( 'bth_question' !== get_post_type( $post_id ) ) {
        return;
    }

    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    if ( isset( $_POST['bth_cbt_difficulty'] ) ) {

        $difficulty = sanitize_text_field(
            wp_unslash( $_POST['bth_cbt_difficulty'] )
        );

        $allowed_difficulties = array(
            'easy',
            'medium',
            'hard',
        );

        if ( in_array( $difficulty, $allowed_difficulties, true ) ) {

            update_post_meta(
                $post_id,
                '_bth_cbt_difficulty',
                $difficulty
            );

        }

    }

    if ( isset( $_POST['bth_cbt_review_status'] ) ) {

        $review_status = sanitize_text_field(
            wp_unslash( $_POST['bth_cbt_review_status'] )
        );

        $allowed_statuses = array(
            'pending',
            'approved',
            'rejected',
        );

        if ( in_array( $review_status, $allowed_statuses, true ) ) {

            update_post_meta(
                $post_id,
                '_bth_cbt_review_status',
                $review_status
            );

        }

    }

}

add_action(
    'save_post',
    'bth_cbt_save_question_settings'
);