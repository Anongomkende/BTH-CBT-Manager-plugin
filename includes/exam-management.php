
<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register Examination Categories.
 *
 * Categories such as WAEC, NECO, JAMB, BECE and NABTEB
 * can be assigned to multiple subjects.
 */
function bth_cbt_register_exam_categories() {

    register_taxonomy(
        'bth_exam_category',
        array( 'bth_subject' ),
        array(
            'labels' => array(
                'name'                       => 'Examination Categories',
                'singular_name'              => 'Examination Category',
                'search_items'                => 'Search Examination Categories',
                'all_items'                   => 'All Examination Categories',
                'parent_item'                 => 'Parent Examination Category',
                'parent_item_colon'           => 'Parent Examination Category:',
                'edit_item'                   => 'Edit Examination Category',
                'update_item'                 => 'Update Examination Category',
                'add_new_item'                => 'Add New Examination Category',
                'new_item_name'               => 'New Examination Category Name',
                'menu_name'                   => 'Examination Categories',
            ),

            'public'            => false,
            'show_ui'            => true,
            'show_admin_column'  => true,
            'hierarchical'       => true,
            'show_in_rest'       => true,
            'show_tagcloud'      => false,
            'show_in_quick_edit' => true,
        )
    );

}

add_action( 'init', 'bth_cbt_register_exam_categories' );


/**
 * Register Subjects.
 *
 * Subjects are now independent from examinations.
 * A subject can be assigned to multiple examination categories.
 */
function bth_cbt_register_subjects() {

    register_post_type(
        'bth_subject',
        array(
            'labels' => array(
                'name'                  => 'Subjects',
                'singular_name'         => 'Subject',
                'add_new'               => 'Add Subject',
                'add_new_item'          => 'Add New Subject',
                'edit_item'             => 'Edit Subject',
                'new_item'              => 'New Subject',
                'view_item'             => 'View Subject',
                'search_items'          => 'Search Subjects',
                'not_found'             => 'No subjects found',
                'not_found_in_trash'    => 'No subjects found in Trash',
                'all_items'             => 'All Subjects',
                'menu_name'             => 'Subjects',
            ),

            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'menu_icon'    => 'dashicons-book',
            'supports'     => array(
                'title',
                'editor',
            ),
        )
    );

}

add_action( 'init', 'bth_cbt_register_subjects' );


/**
 * Register Examination Types.
 *
 * These records can still be used for examination configuration.
 * Subject assignment is now managed through Examination Categories.
 */
function bth_cbt_register_examinations() {

    register_post_type(
        'bth_examination',
        array(
            'labels' => array(
                'name'                  => 'Examinations',
                'singular_name'         => 'Examination',
                'add_new'               => 'Add Examination',
                'add_new_item'          => 'Add New Examination',
                'edit_item'             => 'Edit Examination',
                'new_item'              => 'New Examination',
                'view_item'             => 'View Examination',
                'search_items'          => 'Search Examinations',
                'not_found'             => 'No examinations found',
                'not_found_in_trash'    => 'No examinations found in Trash',
                'all_items'             => 'All Examinations',
                'menu_name'             => 'Examinations',
            ),

            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => true,
            'show_in_rest' => true,
            'menu_icon'    => 'dashicons-clipboard',
            'supports'     => array(
                'title',
                'editor',
            ),
        )
    );

}

add_action( 'init', 'bth_cbt_register_examinations' );


/**
 * Add Subject Instructions Meta Box.
 *
 * Replaces the previous mandatory single-examination assignment.
 */
function bth_cbt_add_subject_exam_meta_box() {

    add_meta_box(
        'bth_cbt_subject_exam',
        'Subject Configuration',
        'bth_cbt_subject_exam_meta_box_callback',
        'bth_subject',
        'normal',
        'high'
    );

}

add_action( 'add_meta_boxes', 'bth_cbt_add_subject_exam_meta_box' );


/**
 * Display Subject Configuration Instructions.
 */
function bth_cbt_subject_exam_meta_box_callback( $post ) {

    $categories = wp_get_object_terms(
        $post->ID,
        'bth_exam_category',
        array(
            'fields' => 'names',
        )
    );

    ?>

    <div style="padding:10px 0;">

        <h3>Subject Library</h3>

        <p>
            This subject is part of the central CBT subject library.
            It can be used for general practice and assigned to
            multiple examination categories.
        </p>

        <hr>

        <h3>Examination Categories</h3>

        <p>
            Use the <strong>Examination Categories</strong> section
            to assign this subject to examinations such as:
        </p>

        <ul style="list-style:disc;padding-left:25px;">

            <li>WAEC</li>
            <li>NECO</li>
            <li>JAMB</li>
            <li>BECE</li>
            <li>NABTEB</li>

        </ul>

        <p>
            You can assign this same subject to more than one
            examination category.
        </p>

        <hr>

        <h3>Currently Assigned Categories</h3>

        <?php if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) : ?>

            <p>
                <strong>
                    <?php echo esc_html( implode( ', ', $categories ) ); ?>
                </strong>
            </p>

        <?php else : ?>

            <p>
                <em>
                    This subject is currently available as a general
                    practice subject and has not been assigned to an
                    examination category.
                </em>
            </p>

        <?php endif; ?>

        <hr>

        <p>
            <strong>Important:</strong>
            Do not create duplicate subjects for different examinations.
            Create the subject once and assign the appropriate
            examination categories.
        </p>

    </div>

    <?php

}


/**
 * Get Examination Categories Assigned to a Subject.
 *
 * @param int $subject_id Subject ID.
 * @return array
 */
function bth_cbt_get_subject_exam_categories( $subject_id ) {

    $subject_id = absint( $subject_id );

    if ( ! $subject_id ) {
        return array();
    }

    $terms = wp_get_object_terms(
        $subject_id,
        'bth_exam_category',
        array(
            'fields' => 'ids',
        )
    );

    if ( is_wp_error( $terms ) || empty( $terms ) ) {
        return array();
    }

    return array_map( 'absint', $terms );

}


/**
 * Get Subjects Assigned to an Examination Category.
 *
 * @param int $category_id Examination Category Term ID.
 * @return array
 */
function bth_cbt_get_category_subjects( $category_id ) {

    $category_id = absint( $category_id );

    if ( ! $category_id ) {
        return array();
    }

    $subjects = get_posts(
        array(
            'post_type'      => 'bth_subject',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'tax_query'      => array(
                array(
                    'taxonomy' => 'bth_exam_category',
                    'field'    => 'term_id',
                    'terms'    => $category_id,
                ),
            ),
        )
    );

    return $subjects;

}


/**
 * Get All Available General Practice Subjects.
 *
 * This includes every published subject in the central subject library.
 *
 * @return array
 */
function bth_cbt_get_general_practice_subjects() {

    return get_posts(
        array(
            'post_type'      => 'bth_subject',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );

}


/**
 * Get Subjects Assigned to Multiple Examination Categories.
 *
 * @param array $category_ids Category Term IDs.
 * @return array
 */
function bth_cbt_get_subjects_by_exam_categories( $category_ids = array() ) {

    $category_ids = array_map(
        'absint',
        (array) $category_ids
    );

    $category_ids = array_filter( $category_ids );

    if ( empty( $category_ids ) ) {
        return array();
    }

    return get_posts(
        array(
            'post_type'      => 'bth_subject',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'tax_query'      => array(
                array(
                    'taxonomy' => 'bth_exam_category',
                    'field'    => 'term_id',
                    'terms'    => $category_ids,
                    'operator'  => 'IN',
                ),
            ),
        )
    );

}


/**
 * Get All Examination Categories.
 *
 * @return array
 */
function bth_cbt_get_all_exam_categories() {

    $categories = get_terms(
        array(
            'taxonomy'   => 'bth_exam_category',
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        )
    );

    if ( is_wp_error( $categories ) ) {
        return array();
    }

    return $categories;

}


/**
 * Legacy Compatibility.
 *
 * Previously, subjects were assigned to a single examination
 * through the _bth_cbt_subject_exam meta field.
 *
 * This function remains available so older records can still
 * be accessed while the student examination system is updated.
 *
 * @param int $subject_id Subject ID.
 * @return int
 */
function bth_cbt_get_legacy_subject_exam_id( $subject_id ) {

    return absint(
        get_post_meta(
            absint( $subject_id ),
            '_bth_cbt_subject_exam',
            true
        )
    );

}
