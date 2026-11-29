<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register Import Questions submenu.
 */
function bth_cbt_register_import_questions_menu() {

    add_submenu_page(
        'bth-cbt-manager',
        'Import Questions',
        'Import Questions',
        'manage_options',
        'bth-cbt-import-questions',
        'bth_cbt_import_questions_page'
    );
}
add_action( 'admin_menu', 'bth_cbt_register_import_questions_menu', 20 );


/**
 * Get available examinations.
 */
function bth_cbt_get_import_examinations() {

    return get_posts(
        array(
            'post_type'      => 'bth_examination',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        )
    );
}


/**
 * Get available subjects.
 */
function bth_cbt_get_import_subjects() {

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
 * Retrieve import session.
 */
function bth_cbt_get_import_records( $import_id ) {

    $import_id = sanitize_text_field( $import_id );

    if ( empty( $import_id ) ) {
        return false;
    }

    $import_data = get_transient(
        'bth_cbt_import_' . $import_id
    );

    if ( ! is_array( $import_data ) ) {
        return false;
    }

    if (
        empty( $import_data['user_id'] ) ||
        (int) $import_data['user_id'] !== get_current_user_id()
    ) {
        return false;
    }

    return $import_data;
}


/**
 * Main import page.
 */
function bth_cbt_import_questions_page() {

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $import_id = isset( $_GET['import_id'] )
        ? sanitize_text_field( wp_unslash( $_GET['import_id'] ) )
        : '';

    echo '<div class="wrap">';
    echo '<h1>BTH CBT Question Importer</h1>';

    if ( ! empty( $import_id ) ) {

        $import_data = bth_cbt_get_import_records( $import_id );

        if ( ! $import_data ) {

            echo '<div class="notice notice-error"><p>This import session is invalid or has expired. Please upload the document again.</p></div>';

            bth_cbt_render_import_upload_form();

        } else {

            bth_cbt_render_document_processor(
                $import_id,
                $import_data
            );
        }

    } else {

        bth_cbt_render_import_upload_form();
    }

    echo '</div>';
}


/**
 * Render upload form.
 */
function bth_cbt_render_import_upload_form() {

    $examinations = bth_cbt_get_import_examinations();
    $subjects     = bth_cbt_get_import_subjects();
    ?>

    <div class="card" style="max-width:850px;padding:25px;margin-top:20px;">

        <h2>Upload Question Document</h2>

        <p>
            Upload a PDF or DOCX document containing examination questions
            and, preferably, its answer key.
        </p>

        <p>
            The system will automatically extract questions, options,
            and correct answers from the answer key.
        </p>

        <p class="description">
            Subjects are selected from the central BTH subject library and
            can be reused across examinations. The examination selected here
            records the source examination for the imported questions.
        </p>

        <form method="post"
              action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
              enctype="multipart/form-data">

            <input type="hidden"
                   name="action"
                   value="bth_cbt_handle_question_document_upload">

            <?php
            wp_nonce_field(
                'bth_cbt_upload_question_document',
                'bth_cbt_upload_nonce'
            );
            ?>

            <table class="form-table">

                <tr>
                    <th>
                        <label for="bth_cbt_exam">Examination</label>
                    </th>

                    <td>
                        <select name="exam_id"
                                id="bth_cbt_exam"
                                required
                                style="min-width:300px;">

                            <option value="">Select Examination</option>

                            <?php foreach ( $examinations as $exam ) : ?>

                                <option value="<?php echo esc_attr( $exam->ID ); ?>">
                                    <?php echo esc_html( $exam->post_title ); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </td>
                </tr>

                <tr>
                    <th>
                        <label for="bth_cbt_subject">Subject</label>
                    </th>

                    <td>
                        <select name="subject_id"
                                id="bth_cbt_subject"
                                required
                                style="min-width:300px;">

                            <option value="">Select Subject</option>

                            <?php foreach ( $subjects as $subject ) : ?>

                                <option value="<?php echo esc_attr( $subject->ID ); ?>">

                                    <?php echo esc_html( $subject->post_title ); ?>

                                </option>

                            <?php endforeach; ?>

                        </select>
                    </td>
                </tr>

                <tr>
                    <th>
                        <label for="bth_cbt_year">Question Year</label>
                    </th>

                    <td>
                        <input type="number"
                               name="year"
                               id="bth_cbt_year"
                               min="1900"
                               max="2100"
                               placeholder="e.g. 2024">
                    </td>
                </tr>

                <tr>
                    <th>
                        <label for="bth_cbt_document">Question Document</label>
                    </th>

                    <td>
                        <input type="file"
                               name="question_document"
                               id="bth_cbt_document"
                               accept=".pdf,.docx"
                               required>

                        <p class="description">
                            Accepted formats: PDF and DOCX.
                            Maximum file size: 25MB.
                        </p>
                    </td>
                </tr>

            </table>

            <?php submit_button( 'Upload and Continue' ); ?>

        </form>

    </div>

    <?php
}


/**
 * Custom upload directory.
 */
function bth_cbt_question_import_upload_dir( $upload_dir ) {

    $upload_dir['subdir'] = '/bth-cbt-imports';

    $upload_dir['path'] =
        $upload_dir['basedir'] . '/bth-cbt-imports';

    $upload_dir['url'] =
        $upload_dir['baseurl'] . '/bth-cbt-imports';

    return $upload_dir;
}


/**
 * Handle question document upload.
 */
function bth_cbt_handle_question_document_upload() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'You do not have permission to upload question documents.' );
    }

    if (
        ! isset( $_POST['bth_cbt_upload_nonce'] ) ||
        ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash( $_POST['bth_cbt_upload_nonce'] )
            ),
            'bth_cbt_upload_question_document'
        )
    ) {
        wp_die( 'Security verification failed.' );
    }

    $exam_id = isset( $_POST['exam_id'] )
        ? absint( $_POST['exam_id'] )
        : 0;

    $subject_id = isset( $_POST['subject_id'] )
        ? absint( $_POST['subject_id'] )
        : 0;

    $year = isset( $_POST['year'] )
        ? absint( $_POST['year'] )
        : 0;

    $exam    = get_post( $exam_id );
    $subject = get_post( $subject_id );

    if (
        ! $exam ||
        'bth_examination' !== $exam->post_type ||
        'publish' !== $exam->post_status ||
        ! $subject ||
        'bth_subject' !== $subject->post_type ||
        'publish' !== $subject->post_status
    ) {
        wp_die( 'Please select a valid examination and subject.' );
    }

    // Subjects belong to the central subject library and may be reused
    // across multiple examination categories. Do not enforce the legacy
    // single-examination subject meta field here.

    if (
        empty( $_FILES['question_document']['name'] ) ||
        ! empty( $_FILES['question_document']['error'] )
    ) {
        wp_die( 'Please select a valid document to upload.' );
    }

    $file_name = sanitize_file_name(
        $_FILES['question_document']['name']
    );

    $extension = strtolower(
        pathinfo( $file_name, PATHINFO_EXTENSION )
    );

    if ( ! in_array( $extension, array( 'pdf', 'docx' ), true ) ) {
        wp_die( 'Only PDF and DOCX documents are accepted.' );
    }

    if (
        ! empty( $_FILES['question_document']['size'] ) &&
        $_FILES['question_document']['size'] > 25 * MB_IN_BYTES
    ) {
        wp_die( 'The document is too large. Maximum file size is 25MB.' );
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';

    add_filter(
        'upload_dir',
        'bth_cbt_question_import_upload_dir'
    );

    $upload = wp_handle_upload(
        $_FILES['question_document'],
        array(
            'test_form' => false,
            'mimes'     => array(
                'pdf'  => 'application/pdf',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ),
        )
    );

    remove_filter(
        'upload_dir',
        'bth_cbt_question_import_upload_dir'
    );

    if ( isset( $upload['error'] ) ) {
        wp_die( esc_html( $upload['error'] ) );
    }

    $import_id = wp_generate_password(
        20,
        false,
        false
    );

    $import_data = array(
        'user_id'    => get_current_user_id(),
        'exam_id'    => $exam_id,
        'subject_id' => $subject_id,
        'year'       => $year,
        'file_path'  => $upload['file'],
        'file_url'   => $upload['url'],
        'file_name'  => $file_name,
        'extension'  => $extension,
        'created_at' => time(),
    );

    set_transient(
        'bth_cbt_import_' . $import_id,
        $import_data,
        DAY_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page'      => 'bth-cbt-import-questions',
                'import_id' => $import_id,
            ),
            admin_url( 'admin.php' )
        )
    );

    exit;
}
add_action(
    'admin_post_bth_cbt_handle_question_document_upload',
    'bth_cbt_handle_question_document_upload'
);


/**
 * Render document processor.
 */
function bth_cbt_render_document_processor( $import_id, $import_data ) {

    $exam    = get_post( $import_data['exam_id'] );
    $subject = get_post( $import_data['subject_id'] );

    $ajax_nonce = wp_create_nonce(
        'bth_cbt_import_questions'
    );

    $parse_nonce = wp_create_nonce(
        'bth_cbt_parse_questions'
    );

    $review_nonce = wp_create_nonce(
        'bth_cbt_import_reviewed_questions'
    );
    ?>

    <div class="card"
         style="max-width:1100px;padding:25px;margin-top:20px;">

        <h2>Document Processing</h2>

        <p>
            <strong>Examination:</strong>
            <?php echo esc_html( $exam ? $exam->post_title : '' ); ?>
        </p>

        <p>
            <strong>Subject:</strong>
            <?php echo esc_html( $subject ? $subject->post_title : '' ); ?>
        </p>

        <p>
            <strong>Document:</strong>
            <?php echo esc_html( $import_data['file_name'] ); ?>
        </p>

        <hr>

        <h3>Step 1: Extract Document Text</h3>

        <p>
            Extract the text from your document.
            The answer key should be included if available.
        </p>

        <div id="bth-cbt-rich-document-preview"
             style="display:none;margin:20px 0;padding:20px;background:#fff;border:1px solid #ccd0d4;border-radius:5px;">

            <h3>Original Document Preview</h3>

            <p>
                Use this original document preview to check diagrams, charts,
                tables and page layout while reviewing extracted questions.
                PDF diagrams are shown here as a reference and are not
                automatically attached to individual question records.
            </p>

            <div id="bth-cbt-rich-document-content"
                 style="max-height:600px;overflow:auto;padding:15px;border:1px solid #ddd;background:#fff;">
            </div>

        </div>

        <button type="button"
                class="button button-primary"
                id="bth-cbt-extract-text">

            Extract Document Text

        </button>

        <span id="bth-cbt-extraction-status"
              style="margin-left:10px;"></span>

        <p style="margin-top:15px;">

            <textarea id="bth-cbt-extracted-text"
                      rows="16"
                      style="width:100%;"
                      placeholder="Extracted document text will appear here. You can correct the extracted text before detecting questions."></textarea>

        </p>

        <button type="button"
                class="button"
                id="bth-cbt-save-extracted-text">

            Save Extracted Text

        </button>

        <span id="bth-cbt-save-status"
              style="margin-left:10px;"></span>

        <hr>

        <h3>Step 2: Detect Questions and Answers</h3>

        <p>
            The system will automatically detect questions, options
            and correct answers from the answer key.
        </p>

        <button type="button"
                class="button button-primary"
                id="bth-cbt-detect-questions">

            Detect Questions and Answers

        </button>

        <span id="bth-cbt-detect-status"
              style="margin-left:10px;"></span>

        <div id="bth-cbt-question-paper-preview"
             style="margin-top:25px;"></div>

        <div id="bth-cbt-import-status"
             style="margin-top:15px;"></div>

    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/mammoth/1.6.0/mammoth.browser.min.js"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function () {

        const ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;

        const importId = <?php echo wp_json_encode( $import_id ); ?>;

        const documentUrl = <?php echo wp_json_encode( $import_data['file_url'] ); ?>;

        const extension = <?php echo wp_json_encode( $import_data['extension'] ); ?>;

        const ajaxNonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;

        const parseNonce = <?php echo wp_json_encode( $parse_nonce ); ?>;

        const reviewNonce = <?php echo wp_json_encode( $review_nonce ); ?>;

        const extractButton =
            document.getElementById('bth-cbt-extract-text');

        const saveButton =
            document.getElementById('bth-cbt-save-extracted-text');

        const detectButton =
            document.getElementById('bth-cbt-detect-questions');

        const extractedText =
            document.getElementById('bth-cbt-extracted-text');

        const preview =
            document.getElementById('bth-cbt-question-paper-preview');

        const extractionStatus =
            document.getElementById('bth-cbt-extraction-status');

        const saveStatus =
            document.getElementById('bth-cbt-save-status');

        const detectStatus =
            document.getElementById('bth-cbt-detect-status');

        const importStatus =
            document.getElementById('bth-cbt-import-status');

        let detectedQuestions = [];

        if (window.pdfjsLib) {

            pdfjsLib.GlobalWorkerOptions.workerSrc =
                'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        }


        /**
         * Status message.
         */
        function setStatus( element, message, isError ) {

            element.textContent = message;

            element.style.color =
                isError ? '#b32d2e' : '#008a20';
        }


        /**
         * AJAX request.
         */
        async function postAjax( data ) {

            const response = await fetch(
                ajaxUrl,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: data
                }
            );

            return await response.json();
        }


        /**
         * Extract PDF text while preserving
         * document line structure and positioning.
         */
        async function extractPdf() {

            if ( ! window.pdfjsLib ) {
                throw new Error(
                    'The PDF extraction library could not be loaded.'
                );
            }

            const pdf = await pdfjsLib.getDocument(
                documentUrl
            ).promise;

            let fullText = '';


            /**
             * Reconstruct page text using item positions.
             */
            function reconstructPageText( items ) {

                const textItems = items
                    .filter( function( item ) {

                        return (
                            item.str &&
                            item.str.trim() !== ''
                        );

                    } )
                    .map( function( item ) {

                        return {

                            text: item.str.trim(),

                            x: item.transform
                                ? item.transform[4]
                                : 0,

                            y: item.transform
                                ? item.transform[5]
                                : 0,

                            width: item.width || 0

                        };

                    } );


                /*
                 * Sort items from top to bottom.
                 */
                textItems.sort(
                    function( a, b ) {

                        const verticalDifference =
                            b.y - a.y;

                        if (
                            Math.abs(
                                verticalDifference
                            ) > 3
                        ) {

                            return verticalDifference;
                        }

                        return a.x - b.x;

                    }
                );


                /*
                 * Group items into lines.
                 */
                const lines = [];

                textItems.forEach(
                    function( item ) {

                        let existingLine = null;

                        for (
                            let i = 0;
                            i < lines.length;
                            i++
                        ) {

                            if (
                                Math.abs(
                                    lines[i].y - item.y
                                ) <= 3
                            ) {

                                existingLine =
                                    lines[i];

                                break;
                            }
                        }


                        if ( existingLine ) {

                            existingLine.items.push(
                                item
                            );

                        } else {

                            lines.push(
                                {
                                    y: item.y,

                                    items: [
                                        item
                                    ]
                                }
                            );
                        }
                    }
                );


                /*
                 * Sort lines from top to bottom.
                 */
                lines.sort(
                    function( a, b ) {

                        return b.y - a.y;

                    }
                );


                /*
                 * Reconstruct each line from left to right.
                 */
                const reconstructedLines =
                    lines.map(
                        function( line ) {

                            line.items.sort(
                                function( a, b ) {

                                    return a.x - b.x;

                                }
                            );


                            let lineText = '';

                            let previousItem = null;


                            line.items.forEach(
                                function( item ) {

                                    if ( previousItem ) {

                                        const gap =
                                            item.x -
                                            (
                                                previousItem.x +
                                                previousItem.width
                                            );


                                        /*
                                         * Preserve column spacing.
                                         */
                                        if ( gap > 15 ) {

                                            lineText +=
                                                '     ';

                                        } else {

                                            lineText +=
                                                ' ';
                                        }
                                    }


                                    lineText +=
                                        item.text;


                                    previousItem =
                                        item;
                                }
                            );


                            return lineText.trim();

                        }
                    );


                return reconstructedLines.join(
                    '\n'
                );
            }


            /*
             * Extract each page separately.
             */
            for (
                let pageNumber = 1;
                pageNumber <= pdf.numPages;
                pageNumber++
            ) {

                const page = await pdf.getPage(
                    pageNumber
                );


                const content =
                    await page.getTextContent();


                const pageText =
                    reconstructPageText(
                        content.items
                    );


                fullText +=
                    '\n\n--- Page ' +
                    pageNumber +
                    ' ---\n\n';


                fullText +=
                    pageText;
            }


            return fullText;
        }


        /**
         * Extract DOCX document content.
         *
         * Returns:
         * - html: formatted document content
         * - text: parser-friendly text
         */
        async function extractDocx() {

            const response = await fetch(
                documentUrl,
                {
                    credentials: 'same-origin'
                }
            );

            if ( ! response.ok ) {

                throw new Error(
                    'Could not download the uploaded DOCX document.'
                );
            }

            const arrayBuffer =
                await response.arrayBuffer();


            const result =
                await mammoth.convertToHtml(
                    {
                        arrayBuffer: arrayBuffer
                    },
                    {
                        convertImage: mammoth.images.inline(
                            function( image ) {

                                return image.read(
                                    'base64'
                                ).then(
                                    function( imageBuffer ) {

                                        return {
                                            src:
                                                'data:' +
                                                image.contentType +
                                                ';base64,' +
                                                imageBuffer
                                        };

                                    }
                                );
                            }
                        )
                    }
                );


            const html =
                result.value || '';


            /*
             * Convert DOCX HTML into readable text.
             * Preserve table rows and columns.
             */
            const parser =
                new DOMParser();


            const documentObject =
                parser.parseFromString(
                    html,
                    'text/html'
                );


            documentObject.querySelectorAll(
                'table'
            ).forEach(
                function( table ) {

                    const rows =
                        Array.from(
                            table.querySelectorAll(
                                'tr'
                            )
                        );


                    const tableText =
                        rows.map(
                            function( row ) {

                                const cells =
                                    Array.from(
                                        row.querySelectorAll(
                                            'th, td'
                                        )
                                    );


                                return cells.map(
                                    function( cell ) {

                                        return cell.innerText.trim();

                                    }
                                ).join(
                                    ' | '
                                );

                            }
                        ).join(
                            '\n'
                        );


                    const replacement =
                        documentObject.createElement(
                            'div'
                        );


                    replacement.textContent =
                        tableText;


                    table.replaceWith(
                        replacement
                    );
                }
            );


            /*
             * Convert remaining HTML to readable text.
             */
            const text =
                documentObject.body.innerText
                    .replace( /\r\n/g, '\n' )
                    .replace( /\n{3,}/g, '\n\n' )
                    .trim();


            return {
                html: html,
                text: text
            };
        }


        /**
         * Display the original PDF as a visual reference.
         * This keeps diagrams, charts and page layout visible during review.
         * It does not claim to attach PDF page images to individual questions.
         */
        function renderPdfDocument() {

            const previewContainer = document.getElementById(
                'bth-cbt-rich-document-preview'
            );

            const contentContainer = document.getElementById(
                'bth-cbt-rich-document-content'
            );

            if ( ! previewContainer || ! contentContainer ) {
                return;
            }

            contentContainer.textContent = '';

            const frame = document.createElement( 'iframe' );
            frame.src = documentUrl;
            frame.title = 'Original uploaded PDF question paper';
            frame.style.width = '100%';
            frame.style.height = '650px';
            frame.style.border = '1px solid #ccd0d4';
            frame.setAttribute( 'loading', 'lazy' );

            contentContainer.appendChild( frame );
            previewContainer.style.display = 'block';
        }


        /**
         * Display rich document content safely.
         *
         * Preserves:
         * - Paragraphs
         * - Headings
         * - Tables
         * - Lists
         * - Images
         * - Basic formatting
         */
        function renderRichDocument( html ) {

            const previewContainer =
                document.getElementById(
                    'bth-cbt-rich-document-preview'
                );


            const contentContainer =
                document.getElementById(
                    'bth-cbt-rich-document-content'
                );


            if (
                ! previewContainer ||
                ! contentContainer
            ) {
                return;
            }


            const parser =
                new DOMParser();


            const parsedDocument =
                parser.parseFromString(
                    html,
                    'text/html'
                );


            /*
             * Remove unsafe elements.
             */
            parsedDocument.querySelectorAll(
                'script, iframe, object, embed, form, input, button, style'
            ).forEach(
                function( element ) {

                    element.remove();

                }
            );


            /*
             * Allow only safe document elements.
             */
            const allowedTags = [
                'P',
                'BR',
                'DIV',
                'SPAN',
                'STRONG',
                'B',
                'EM',
                'I',
                'U',
                'H1',
                'H2',
                'H3',
                'H4',
                'H5',
                'H6',
                'UL',
                'OL',
                'LI',
                'TABLE',
                'THEAD',
                'TBODY',
                'TR',
                'TH',
                'TD',
                'IMG',
                'BLOCKQUOTE',
                'PRE',
                'CODE'
            ];


            parsedDocument.body.querySelectorAll(
                '*'
            ).forEach(
                function( element ) {

                    /*
                     * Remove elements that are not allowed.
                     */
                    if (
                        ! allowedTags.includes(
                            element.tagName
                        )
                    ) {

                        element.replaceWith(
                            ...element.childNodes
                        );

                        return;
                    }


                    /*
                     * Remove unsafe attributes.
                     */
                    Array.from(
                        element.attributes
                    ).forEach(
                        function( attribute ) {

                            const name =
                                attribute.name.toLowerCase();


                            if (
                                name.startsWith( 'on' ) ||
                                name === 'srcdoc' ||
                                name === 'style'
                            ) {

                                element.removeAttribute(
                                    attribute.name
                                );
                            }
                        }
                    );


                    /*
                     * Image handling.
                     */
                    if (
                        element.tagName === 'IMG'
                    ) {

                        const src =
                            element.getAttribute(
                                'src'
                            ) || '';


                        /*
                         * Allow embedded document images.
                         */
                        if (
                            ! src.startsWith(
                                'data:image/'
                            )
                        ) {

                            element.remove();
                        }


                        element.setAttribute(
                            'alt',
                            element.getAttribute(
                                'alt'
                            ) || 'Document image'
                        );


                        element.style.maxWidth =
                            '100%';

                        element.style.height =
                            'auto';
                    }


                    /*
                     * Table presentation.
                     */
                    if (
                        [
                            'TABLE',
                            'TH',
                            'TD'
                        ].includes(
                            element.tagName
                        )
                    ) {

                        element.style.border =
                            '1px solid #ccc';

                        element.style.padding =
                            '8px';
                    }


                    if (
                        element.tagName === 'TABLE'
                    ) {

                        element.style.borderCollapse =
                            'collapse';

                        element.style.width =
                            '100%';

                        element.style.margin =
                            '15px 0';
                    }
                }
            );


            /*
             * Display sanitized document HTML.
             */
            contentContainer.innerHTML =
                parsedDocument.body.innerHTML;


            previewContainer.style.display =
                'block';
        }


        /**
         * Extract document text.
         */
        extractButton.addEventListener(
            'click',
            async function() {

                extractButton.disabled = true;

                setStatus(
                    extractionStatus,
                    'Extracting document content...',
                    false
                );

                try {

                    let text = '';

                    if ( extension === 'pdf' ) {

                        text = await extractPdf();

                        // Keep the original PDF visible for checking diagrams,
                        // charts and layout that text extraction cannot capture.
                        renderPdfDocument();

                    } else if ( extension === 'docx' ) {

                        const extracted =
                            await extractDocx();


                        text =
                            extracted.text;


                        /*
                         * Show formatted DOCX document.
                         */
                        renderRichDocument(
                            extracted.html
                        );

                    } else {

                        throw new Error(
                            'Unsupported document format.'
                        );
                    }


                    /*
                     * Populate the parser text.
                     */
                    extractedText.value =
                        text;


                    setStatus(
                        extractionStatus,
                        'Extraction completed successfully. Review the extracted text before detecting questions.',
                        false
                    );

                } catch ( error ) {

                    console.error(
                        'BTH CBT extraction error:',
                        error
                    );


                    setStatus(
                        extractionStatus,
                        error.message ||
                        'Document extraction failed.',
                        true
                    );

                } finally {

                    extractButton.disabled =
                        false;
                }
            }
        );


        /**
         * Save extracted text.
         */
        saveButton.addEventListener(
            'click',
            async function() {

                const text =
                    extractedText.value.trim();


                if ( ! text ) {

                    setStatus(
                        saveStatus,
                        'There is no extracted text to save.',
                        true
                    );

                    return;
                }


                saveButton.disabled =
                    true;


                setStatus(
                    saveStatus,
                    'Saving extracted text...',
                    false
                );


                try {

                    const data =
                        new FormData();


                    data.append(
                        'action',
                        'bth_cbt_save_extracted_text'
                    );


                    data.append(
                        'nonce',
                        ajaxNonce
                    );


                    data.append(
                        'import_id',
                        importId
                    );


                    data.append(
                        'text',
                        text
                    );


                    const result =
                        await postAjax(
                            data
                        );


                    if ( ! result.success ) {

                        throw new Error(
                            result.data &&
                            result.data.message

                                ? result.data.message

                                : 'Could not save extracted text.'
                        );
                    }


                    setStatus(
                        saveStatus,
                        'Extracted text saved successfully.',
                        false
                    );

                } catch ( error ) {

                    setStatus(
                        saveStatus,
                        error.message,
                        true
                    );

                } finally {

                    saveButton.disabled =
                        false;
                }
            }
        );


        /**
         * Create a preview field.
         */
        function createField(
            label,
            value,
            fieldName,
            multiline
        ) {

            const wrapper =
                document.createElement(
                    'div'
                );


            wrapper.style.marginBottom =
                '12px';


            const fieldLabel =
                document.createElement(
                    'label'
                );


            fieldLabel.textContent =
                label;


            fieldLabel.style.display =
                'block';


            fieldLabel.style.fontWeight =
                '600';


            fieldLabel.style.marginBottom =
                '5px';


            let field;


            if ( multiline ) {

                field =
                    document.createElement(
                        'textarea'
                    );


                field.rows =
                    3;

            } else {

                field =
                    document.createElement(
                        'input'
                    );


                field.type =
                    'text';
            }


            field.value =
                value || '';


            field.dataset.field =
                fieldName;


            field.style.width =
                '100%';


            wrapper.appendChild(
                fieldLabel
            );


            wrapper.appendChild(
                field
            );


            return wrapper;
        }


        /**
         * Normalize parser question data.
         *
         * Supports:
         * - question
         * - question_text
         * - text
         * - content
         * - title
         *
         * Supports options as arrays, objects,
         * or separate fields.
         *
         * Supports answer aliases.
         */
        function normalizeQuestionData(
            question,
            index
        ) {

            if (
                ! question ||
                typeof question !== 'object'
            ) {

                question = {};
            }


            /*
             * Detect question text.
             */
            const questionText =
                question.question ||
                question.question_text ||
                question.text ||
                question.content ||
                question.title ||
                '';


            /*
             * Detect options.
             */
            let options = {};


            if (
                question.options &&
                typeof question.options === 'object'
            ) {

                if (
                    Array.isArray(
                        question.options
                    )
                ) {

                    options = {

                        A: question.options[0] || '',

                        B: question.options[1] || '',

                        C: question.options[2] || '',

                        D: question.options[3] || '',

                        E: question.options[4] || ''
                    };

                } else {

                    options = {

                        A:
                            question.options.A ||
                            question.options.a ||
                            '',

                        B:
                            question.options.B ||
                            question.options.b ||
                            '',

                        C:
                            question.options.C ||
                            question.options.c ||
                            '',

                        D:
                            question.options.D ||
                            question.options.d ||
                            '',

                        E:
                            question.options.E ||
                            question.options.e ||
                            ''
                    };
                }
            }


            /*
             * Detect separate option fields.
             */
            options.A =
                options.A ||
                question.option_A ||
                question.option_a ||
                question.optionA ||
                question.A ||
                question.a ||
                '';

            options.B =
                options.B ||
                question.option_B ||
                question.option_b ||
                question.optionB ||
                question.B ||
                question.b ||
                '';

            options.C =
                options.C ||
                question.option_C ||
                question.option_c ||
                question.optionC ||
                question.C ||
                question.c ||
                '';

            options.D =
                options.D ||
                question.option_D ||
                question.option_d ||
                question.optionD ||
                question.D ||
                question.d ||
                '';

            options.E =
                options.E ||
                question.option_E ||
                question.option_e ||
                question.optionE ||
                question.E ||
                question.e ||
                '';


            /*
             * Detect correct answer.
             */
            let answer =
                question.correct_answer ||
                question.answer ||
                question.correct ||
                question.answer_key ||
                question.key ||
                '';


            answer = String( answer )
                .trim()
                .toUpperCase();


            /*
             * Convert formats such as:
             *
             * Option C
             * Answer: C
             * Correct answer is C
             */
            const answerMatch =
                answer.match(
                    /\b([ABCDE])\b/
                );


            if ( answerMatch ) {

                answer =
                    answerMatch[1];
            }


            /*
             * Return standardized question.
             */
            return {

                number:
                    question.number ||
                    question.question_number ||
                    question.no ||
                    index + 1,

                question:
                    String( questionText ),

                question_html:
                    String( question.question_html || question.rich_question || '' ),

                options:
                    options,

                options_html:
                    question.options_html && typeof question.options_html === 'object'
                        ? question.options_html
                        : {},

                correct_answer:
                    [
                        'A',
                        'B',
                        'C',
                        'D',
                        'E'
                    ].includes( answer )
                        ? answer
                        : '',

                explanation:
                    question.explanation ||
                    question.reason ||
                    '',

                answer_source:
                    question.answer_source ||
                    ''
            };
        }


        /** Sanitize extracted document HTML for review rendering. */
        function sanitizeReviewHtml( html ) {
            const parser = new DOMParser();
            const parsed = parser.parseFromString( String( html || '' ), 'text/html' );
            const allowed = [ 'P', 'BR', 'DIV', 'SPAN', 'STRONG', 'B', 'EM', 'I', 'U', 'H1', 'H2', 'H3', 'H4', 'UL', 'OL', 'LI', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD', 'IMG', 'BLOCKQUOTE', 'PRE', 'CODE', 'SUP', 'SUB' ];
            parsed.body.querySelectorAll( 'script,style,iframe,object,embed,form,button,input,svg,video,audio' ).forEach( el => el.remove() );
            parsed.body.querySelectorAll( '*' ).forEach( el => {
                if ( ! allowed.includes( el.tagName ) ) { el.replaceWith( ...el.childNodes ); return; }
                Array.from( el.attributes ).forEach( attr => {
                    const name = attr.name.toLowerCase();
                    if ( name.startsWith( 'on' ) || name === 'style' || name === 'srcdoc' || ( name !== 'src' && name !== 'alt' && name !== 'title' && name !== 'colspan' && name !== 'rowspan' ) ) el.removeAttribute( attr.name );
                } );
                if ( el.tagName === 'IMG' ) {
                    const src = el.getAttribute( 'src' ) || '';
                    if ( ! /^(https?:\/\/|data:image\/(?:png|jpeg|gif|webp);base64,)/i.test( src ) ) el.remove();
                    else { el.setAttribute( 'alt', el.getAttribute( 'alt' ) || 'Question image' ); el.style && el.removeAttribute( 'style' ); }
                }
            } );
            return parsed.body.innerHTML;
        }

        function htmlToPlainText( html ) {
            const doc = new DOMParser().parseFromString( String( html || '' ), 'text/html' );
            return ( doc.body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
        }

        /**
         * Render detected questions.
         */
        function renderQuestions( questions ) {

            preview.innerHTML = '';

            detectedQuestions = Array.isArray( questions )
                ? questions.map( normalizeQuestionData )
                : [];

            if ( ! detectedQuestions.length ) {
                preview.textContent = 'No questions were detected. Review the extracted text and try again.';
                return;
            }

            const style = document.createElement( 'style' );
            style.textContent = `
                .bth-cbt-paper { background:#fff; border:1px solid #d0d7de; border-radius:8px; padding:24px; margin:18px 0; box-shadow:0 1px 3px rgba(0,0,0,.06); }
                .bth-cbt-paper-header { display:flex; justify-content:space-between; align-items:center; gap:12px; border-bottom:1px solid #e5e7eb; padding-bottom:12px; margin-bottom:18px; }
                .bth-cbt-paper-number { font-size:16px; font-weight:700; }
                .bth-cbt-paper-status { font-size:13px; font-weight:600; padding:6px 10px; border-radius:20px; }
                .bth-cbt-paper-status.identified { color:#166534; background:#dcfce7; }
                .bth-cbt-paper-status.unidentified { color:#92400e; background:#fef3c7; }
                .bth-cbt-paper-question { font-size:16px; line-height:1.7; font-weight:500; margin:0 0 20px; white-space:pre-wrap; }
                .bth-cbt-paper-option { display:flex; gap:12px; align-items:flex-start; border:1px solid #dcdcde; border-radius:6px; padding:12px 14px; margin:10px 0; background:#fff; }
                .bth-cbt-paper-option.correct { border:2px solid #16a34a; background:#f0fdf4; }
                .bth-cbt-option-letter { flex:0 0 30px; width:30px; height:30px; border-radius:50%; display:flex; align-items:center; justify-content:center; background:#f1f5f9; font-weight:700; }
                .bth-cbt-paper-option.correct .bth-cbt-option-letter { color:#fff; background:#16a34a; }
                .bth-cbt-option-content { flex:1; min-width:0; line-height:1.6; white-space:pre-wrap; }
                .bth-cbt-option-correct-label { color:#15803d; font-size:12px; font-weight:700; margin-top:4px; }
                .bth-cbt-paper-editable { outline:none; border-radius:3px; }
                .bth-cbt-paper-editable:focus { box-shadow:0 0 0 2px #2271b1; background:#fff; }
                .bth-cbt-paper-controls { margin-top:18px; padding:14px; background:#f6f7f7; border-radius:6px; }
                .bth-cbt-paper-controls label { font-weight:600; margin-right:8px; }
                .bth-cbt-answer-select { min-width:150px; }
                .bth-cbt-paper-warning { font-weight:600; margin-top:12px; }
                .bth-cbt-paper-instructions { background:#f0f6fc; border-left:4px solid #2271b1; padding:12px 16px; margin:16px 0; }
            `;
            preview.appendChild( style );

            const heading = document.createElement( 'h3' );
            heading.textContent = 'Question Paper Preview';
            preview.appendChild( heading );

            const instructions = document.createElement( 'p' );
            instructions.className = 'bth-cbt-paper-instructions';
            instructions.innerHTML = '<strong>Review the questions as they would appear on a CBT exam.</strong> Click any question or option text to edit it. The identified correct answer is highlighted in green.';
            preview.appendChild( instructions );

            const summary = document.createElement( 'div' );
            summary.id = 'bth-cbt-answer-summary';
            summary.style.cssText = 'padding:12px;margin-bottom:20px;background:#f0f6fc;border-left:4px solid #2271b1;border-radius:3px;';
            preview.appendChild( summary );

            function updateSummary() {
                const cards = preview.querySelectorAll( '.bth-cbt-review-card' );
                let matched = 0;
                cards.forEach( function( card ) {
                    const answer = card.querySelector( '[data-field="answer"]' );
                    if ( answer && ['A','B','C','D','E'].includes( answer.value ) ) matched++;
                });
                summary.innerHTML = '<strong>Answer key matching summary:</strong> ' + matched + ' questions have identified answers. ' + (cards.length - matched) + ' questions remain unanswered.';
            }

            detectedQuestions.forEach( function( question, index ) {
                const card = document.createElement( 'div' );
                card.className = 'bth-cbt-review-card bth-cbt-paper';
                card.dataset.index = index;

                const header = document.createElement( 'div' );
                header.className = 'bth-cbt-paper-header';

                const title = document.createElement( 'div' );
                title.className = 'bth-cbt-paper-number';
                title.textContent = 'Question ' + ( question.number || index + 1 );
                header.appendChild( title );

                const status = document.createElement( 'span' );
                status.className = 'bth-cbt-paper-status';
                header.appendChild( status );
                card.appendChild( header );

                const questionText = document.createElement( 'div' );
                questionText.className = 'bth-cbt-paper-question bth-cbt-paper-editable';
                questionText.contentEditable = 'true';
                questionText.dataset.field = 'question';
                questionText.innerHTML = sanitizeReviewHtml( question.question_html || '' ) || ( question.question || '' ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /\n/g, '<br>' );
                questionText.setAttribute( 'role', 'textbox' );
                questionText.setAttribute( 'aria-label', 'Edit question text' );
                card.appendChild( questionText );

                const options = question.options || {};
                const optionRows = {};

                ['A','B','C','D','E'].forEach( function( letter ) {
                    const row = document.createElement( 'div' );
                    row.className = 'bth-cbt-paper-option';
                    row.dataset.option = letter;

                    const badge = document.createElement( 'div' );
                    badge.className = 'bth-cbt-option-letter';
                    badge.textContent = letter;
                    row.appendChild( badge );

                    const contentWrap = document.createElement( 'div' );
                    contentWrap.className = 'bth-cbt-option-content';

                    const optionText = document.createElement( 'div' );
                    optionText.className = 'bth-cbt-paper-editable';
                    optionText.contentEditable = 'true';
                    optionText.dataset.field = 'option_' + letter;
                    optionText.innerHTML = sanitizeReviewHtml( question.options_html && question.options_html[letter] ? question.options_html[letter] : '' ) || ( options[letter] || '' ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /\n/g, '<br>' );
                    optionText.setAttribute( 'role', 'textbox' );
                    optionText.setAttribute( 'aria-label', 'Edit option ' + letter );
                    contentWrap.appendChild( optionText );

                    const correctLabel = document.createElement( 'div' );
                    correctLabel.className = 'bth-cbt-option-correct-label';
                    correctLabel.textContent = '✓ CORRECT ANSWER';
                    correctLabel.style.display = 'none';
                    contentWrap.appendChild( correctLabel );

                    row.appendChild( contentWrap );
                    card.appendChild( row );
                    optionRows[letter] = { row: row, label: correctLabel };
                });

                const controls = document.createElement( 'div' );
                controls.className = 'bth-cbt-paper-controls';

                const answerLabel = document.createElement( 'label' );
                answerLabel.textContent = 'Identified Correct Answer:';
                controls.appendChild( answerLabel );

                const answerSelect = document.createElement( 'select' );
                answerSelect.dataset.field = 'answer';
                answerSelect.className = 'bth-cbt-answer-select';

                const blank = document.createElement( 'option' );
                blank.value = '';
                blank.textContent = 'Answer not found';
                answerSelect.appendChild( blank );

                ['A','B','C','D','E'].forEach( function( letter ) {
                    const option = document.createElement( 'option' );
                    option.value = letter;
                    option.textContent = 'Option ' + letter;
                    answerSelect.appendChild( option );
                });

                answerSelect.value = question.correct_answer || '';
                controls.appendChild( answerSelect );

                const answerDescription = document.createElement( 'span' );
                answerDescription.style.marginLeft = '12px';
                answerDescription.style.fontWeight = '600';
                controls.appendChild( answerDescription );
                card.appendChild( controls );

                const warning = document.createElement( 'p' );
                warning.className = 'bth-cbt-paper-warning';
                card.appendChild( warning );

                function updateVisualAnswer() {
                    const selected = answerSelect.value;
                    ['A','B','C','D','E'].forEach( function( letter ) {
                        const isCorrect = selected === letter;
                        optionRows[letter].row.classList.toggle( 'correct', isCorrect );
                        optionRows[letter].label.style.display = isCorrect ? 'block' : 'none';
                    });

                    if ( selected ) {
                        status.textContent = 'Answer identified';
                        status.className = 'bth-cbt-paper-status identified';
                        answerDescription.textContent = '✓ Correct answer: ' + selected;
                        answerDescription.style.color = '#15803d';
                    } else {
                        status.textContent = 'Answer not identified';
                        status.className = 'bth-cbt-paper-status unidentified';
                        answerDescription.textContent = '⚠ No answer key match';
                        answerDescription.style.color = '#b45309';
                    }
                    updateWarning();
                    updateSummary();
                }

                function updateWarning() {
                    const missing = [];
                    if ( ! questionText.textContent.trim() ) missing.push( 'question text' );
                    ['A','B','C','D'].forEach( function( letter ) {
                        if ( ! optionRows[letter].row.querySelector( '[data-field="option_' + letter + '"]' ).textContent.trim() ) missing.push( 'Option ' + letter );
                    });
                    if ( answerSelect.value === 'E' && ! optionRows.E.row.querySelector( '[data-field="option_E"]' ).textContent.trim() ) missing.push( 'Option E' );
                    if ( ! answerSelect.value ) missing.push( 'correct answer' );

                    if ( missing.length ) {
                        warning.style.color = '#b32d2e';
                        warning.textContent = 'Needs attention: ' + missing.join( ', ' ) + '.';
                    } else {
                        warning.style.color = '#15803d';
                        warning.textContent = '✓ Question and correct answer are ready for import.';
                    }
                }

                answerSelect.addEventListener( 'change', updateVisualAnswer );
                card.addEventListener( 'input', updateWarning );
                card.addEventListener( 'keyup', updateWarning );
                card.appendChild( warning );
                preview.appendChild( card );
                updateVisualAnswer();
            });

            const importButton = document.createElement( 'button' );
            importButton.type = 'button';
            importButton.id = 'bth-cbt-import-reviewed-questions';
            importButton.className = 'button button-primary button-large';
            importButton.textContent = 'Import Valid Questions';
            importButton.style.marginTop = '10px';
            preview.appendChild( importButton );

            const importNote = document.createElement( 'p' );
            importNote.innerHTML = '<strong>Import policy:</strong> Questions with complete text, Options A–D and an identified correct answer will be imported. Option E is also preserved and is required when E is selected as the correct answer. Questions without answers or missing information will be skipped and remain available for correction.';
            preview.appendChild( importNote );

            importButton.addEventListener( 'click', importReviewedQuestions );
        }


        /**
         * Collect reviewed questions.
         */
        function collectReviewedQuestions() {

            const cards =
                preview.querySelectorAll(
                    '.bth-cbt-review-card'
                );


            const questions =
                [];


            cards.forEach(
                function( card ) {

                    const question = {

                        question: '',

                        question_html: '',

                        options_html: { A: '', B: '', C: '', D: '', E: '' },

                        options: {
                            A: '',
                            B: '',
                            C: '',
                            D: '',
                            E: ''
                        },

                        correct_answer: '',

                        original_index:
                            card.dataset.index
                    };


                    card.querySelectorAll(
                        '[data-field]'
                    ).forEach(
                        function( field ) {

                            const name =
                                field.dataset.field;


                            if (
                                name === 'question'
                            ) {

                                question.question = htmlToPlainText( field.innerHTML );
                                question.question_html = sanitizeReviewHtml( field.innerHTML );

                            } else if (
                                name === 'answer'
                            ) {

                                question.correct_answer =
                                    field.value.trim();

                            } else if (
                                name.indexOf(
                                    'option_'
                                ) === 0
                            ) {

                                const letter =
                                    name.replace(
                                        'option_',
                                        ''
                                    );


                                question.options[ letter ] = htmlToPlainText( field.innerHTML );
                                question.options_html[ letter ] = sanitizeReviewHtml( field.innerHTML );
                            }
                        }
                    );


                    questions.push(
                        question
                    );
                }
            );


            return questions;
        }


        /**
         * Import reviewed questions.
         *
         * Valid questions are imported.
         * Invalid or unanswered questions remain
         * on the review screen.
         */
        async function importReviewedQuestions() {

            const questions =
                collectReviewedQuestions();


            if (
                ! questions.length
            ) {

                setStatus(
                    importStatus,
                    'There are no remaining questions to import.',
                    true
                );

                return;
            }


            const importButton =
                document.getElementById(
                    'bth-cbt-import-reviewed-questions'
                );


            /*
             * Separate valid and invalid questions.
             */
            const validQuestions =
                [];


            const skippedQuestions =
                [];


            questions.forEach(
                function( question ) {

                    const isValid =

                        question.question !== '' &&

                        question.options.A !== '' &&

                        question.options.B !== '' &&

                        question.options.C !== '' &&

                        question.options.D !== '' &&

                        [ 'A', 'B', 'C', 'D', 'E' ].includes(
                            question.correct_answer
                        ) &&

                        (
                            question.correct_answer !== 'E' ||
                            question.options.E.trim() !== ''
                        );


                    if (
                        isValid
                    ) {

                        validQuestions.push(
                            question
                        );

                    } else {

                        skippedQuestions.push(
                            question
                        );
                    }
                }
            );


            /*
             * Nothing valid to import.
             */
            if (
                validQuestions.length === 0
            ) {

                setStatus(
                    importStatus,
                    'No valid questions are ready for import. Please complete the flagged questions and select their correct answers.',
                    true
                );

                return;
            }


            /*
             * Confirmation.
             */
            const confirmationMessage =

                'You are about to import ' +

                validQuestions.length +

                ' valid question(s).\n\n' +

                skippedQuestions.length +

                ' question(s) will be skipped because they are incomplete or have no correct answer.\n\n' +

                'Do you want to continue?';


            if (
                ! window.confirm(
                    confirmationMessage
                )
            ) {

                return;
            }


            importButton.disabled =
                true;


            importButton.textContent =
                'Importing Questions...';


            setStatus(
                importStatus,

                'Importing ' +
                validQuestions.length +
                ' valid questions...',

                false
            );


            try {

                const data =
                    new FormData();


                data.append(
                    'action',
                    'bth_cbt_import_reviewed_questions'
                );


                data.append(
                    'nonce',
                    reviewNonce
                );


                data.append(
                    'import_id',
                    importId
                );


                /*
                 * Send only valid questions.
                 */
                data.append(
                    'questions',
                    JSON.stringify(
                        validQuestions
                    )
                );


                const result =
                    await postAjax(
                        data
                    );


                if (
                    ! result.success
                ) {

                    throw new Error(
                        result.data &&
                        result.data.message

                            ? result.data.message

                            : 'The reviewed questions could not be imported.'
                    );
                }


                const count =

                    result.data &&
                    result.data.imported !== undefined

                        ? parseInt(
                            result.data.imported,
                            10
                        )

                        : validQuestions.length;


                /*
                 * Remove successfully imported cards.
                 *
                 * This prevents importing them twice.
                 */
                validQuestions.forEach(
                    function( question ) {

                        const card =
                            preview.querySelector(
                                '.bth-cbt-review-card[data-index="' +
                                question.original_index +
                                '"]'
                            );


                        if (
                            card
                        ) {

                            card.remove();
                        }
                    }
                );


                /*
                 * Remaining cards are unanswered
                 * or incomplete questions.
                 */
                const remainingCards =
                    preview.querySelectorAll(
                        '.bth-cbt-review-card'
                    );


                const remainingCount =
                    remainingCards.length;


                /*
                 * Update answer summary.
                 */
                const summary =
                    document.getElementById(
                        'bth-cbt-answer-summary'
                    );


                if (
                    summary
                ) {

                    let matched =
                        0;


                    remainingCards.forEach(
                        function( card ) {

                            const answer =
                                card.querySelector(
                                    '[data-field="answer"]'
                                );


                            if (
                                answer &&
                                [
                                    'A',
                                    'B',
                                    'C',
                                    'D',
                                    'E'
                                ].includes(
                                    answer.value
                                )
                            ) {

                                matched++;
                            }
                        }
                    );


                    summary.innerHTML =

                        '<strong>Remaining questions:</strong> ' +

                        remainingCount +

                        ' question(s) remain for review. ' +

                        matched +

                        ' have answers selected.';
                }


                /*
                 * Success message.
                 */
                let finalMessage =

                    count +

                    ' question(s) imported successfully.';


                if (
                    remainingCount > 0
                ) {

                    finalMessage +=

                        ' ' +

                        remainingCount +

                        ' question(s) remain in the review section and can be corrected and imported later.';
                }


                setStatus(
                    importStatus,
                    finalMessage,
                    false
                );


                /*
                 * Allow another import if
                 * unanswered questions remain.
                 */
                if (
                    remainingCount > 0
                ) {

                    importButton.disabled =
                        false;


                    importButton.textContent =
                        'Import Remaining Questions';

                } else {

                    importButton.disabled =
                        true;


                    importButton.textContent =
                        'All Questions Imported';
                }


            } catch ( error ) {

                setStatus(
                    importStatus,
                    error.message ||
                    'Import failed. Please try again.',
                    true
                );


                importButton.disabled =
                    false;


                importButton.textContent =
                    'Import Valid Questions';
            }
        }


        /**
         * Detect questions and automatically match answers.
         */
        detectButton.addEventListener(
            'click',
            async function() {

                const text =
                    extractedText.value.trim();


                if (
                    ! text
                ) {

                    setStatus(
                        detectStatus,
                        'Extract or enter document text first.',
                        true
                    );

                    return;
                }


                detectButton.disabled =
                    true;


                setStatus(
                    detectStatus,
                    'Saving text and detecting questions and answers...',
                    false
                );


                try {

                    /*
                     * Save extracted text.
                     */
                    const saveData =
                        new FormData();


                    saveData.append(
                        'action',
                        'bth_cbt_save_extracted_text'
                    );


                    saveData.append(
                        'nonce',
                        ajaxNonce
                    );


                    saveData.append(
                        'import_id',
                        importId
                    );


                    saveData.append(
                        'text',
                        text
                    );


                    const saveResult =
                        await postAjax(
                            saveData
                        );


                    if (
                        ! saveResult.success
                    ) {

                        throw new Error(
                            saveResult.data &&
                            saveResult.data.message

                                ? saveResult.data.message

                                : 'Could not save the extracted text.'
                        );
                    }


                    /*
                     * Parse questions and answer keys.
                     */
                    const parseData =
                        new FormData();


                    parseData.append(
                        'action',
                        'bth_cbt_parse_questions'
                    );


                    parseData.append(
                        'nonce',
                        parseNonce
                    );


                    parseData.append(
                        'import_id',
                        importId
                    );


                    parseData.append(
                        'text',
                        text
                    );


                    const parseResult =
                        await postAjax(
                            parseData
                        );


                    if (
                        ! parseResult.success
                    ) {

                        throw new Error(
                            parseResult.data &&
                            parseResult.data.message

                                ? parseResult.data.message

                                : 'Question detection failed.'
                        );
                    }


                    /*
                     * Accept parser response formats.
                     */
                    let questions =
                        parseResult.data;


                    if (
                        questions &&
                        Array.isArray(
                            questions.questions
                        )
                    ) {

                        questions =
                            questions.questions;
                    }


                    if (
                        questions &&
                        Array.isArray(
                            questions.data
                        )
                    ) {

                        questions =
                            questions.data;
                    }


                    if (
                        ! Array.isArray(
                            questions
                        )
                    ) {

                        console.error(
                            'Unexpected BTH CBT parser response:',
                            parseResult
                        );


                        throw new Error(
                            'The parser returned an unexpected response. Please check question-parser.php.'
                        );
                    }


                    /*
                     * Log raw parser output for troubleshooting.
                     */
                    console.log(
                        'BTH CBT raw parser questions:',
                        questions
                    );


                    /*
                     * Display detected questions.
                     */
                    renderQuestions(
                        questions
                    );


                    /*
                     * Calculate matched answers.
                     */
                    const matched =
                        questions.filter(
                            function( question ) {

                                const answer =
                                    question.correct_answer ||
                                    question.answer ||
                                    question.correct ||
                                    question.answer_key ||
                                    '';

                                const normalizedAnswer =
                                    String(
                                        answer
                                    ).toUpperCase().trim();


                                return [
                                    'A',
                                    'B',
                                    'C',
                                    'D',
                                    'E'
                                ].includes(
                                    normalizedAnswer
                                );
                            }
                        ).length;


                    const unmatched =
                        questions.length -
                        matched;


                    setStatus(
                        detectStatus,

                        questions.length +
                        ' questions detected. ' +
                        matched +
                        ' answers matched automatically. ' +
                        unmatched +
                        ' answers not found.',

                        unmatched > 0
                    );


                } catch ( error ) {

                    console.error(
                        'BTH CBT question detection error:',
                        error
                    );


                    setStatus(
                        detectStatus,
                        error.message,
                        true
                    );

                } finally {

                    detectButton.disabled =
                        false;
                }
            }
        );

    });
    </script>

    <?php
}


/**
 * Save extracted document text.
 */
function bth_cbt_save_extracted_text_ajax() {

    if ( ! current_user_can( 'manage_options' ) ) {

        wp_send_json_error(
            array(
                'message' => 'Permission denied.',
            ),
            403
        );
    }

    check_ajax_referer(
        'bth_cbt_import_questions',
        'nonce'
    );


    $import_id = isset( $_POST['import_id'] )
        ? sanitize_text_field(
            wp_unslash( $_POST['import_id'] )
        )
        : '';


    $import_data =
        bth_cbt_get_import_records(
            $import_id
        );


    if ( ! $import_data ) {

        wp_send_json_error(
            array(
                'message' =>
                    'Import session not found or expired.',
            ),
            404
        );
    }


    $text = isset( $_POST['text'] )
        ? sanitize_textarea_field(
            wp_unslash( $_POST['text'] )
        )
        : '';


    if ( '' === trim( $text ) ) {

        wp_send_json_error(
            array(
                'message' =>
                    'No extracted text was received.',
            ),
            400
        );
    }


    set_transient(
        'bth_cbt_extracted_' . $import_id,
        $text,
        DAY_IN_SECONDS
    );


    wp_send_json_success(
        array(
            'message' =>
                'Extracted text saved successfully.',
        )
    );
}

add_action(
    'wp_ajax_bth_cbt_save_extracted_text',
    'bth_cbt_save_extracted_text_ajax'
);