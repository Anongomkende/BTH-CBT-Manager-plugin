<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the topic taxonomy for both subjects and questions.
 * This uses WordPress locally and does not require an external AI service.
 */
function bth_cbt_register_topic_taxonomy() {

    if ( ! taxonomy_exists( 'bth_topic' ) ) {
        register_taxonomy(
            'bth_topic',
            array( 'bth_subject', 'bth_question' ),
            array(
                'labels' => array(
                    'name'          => 'Question Topics',
                    'singular_name' => 'Question Topic',
                ),
                'public'            => false,
                'show_ui'           => true,
                'show_admin_column' => true,
                'show_in_rest'      => true,
                'hierarchical'      => true,
                'rewrite'           => false,
            )
        );
    }
}
add_action( 'init', 'bth_cbt_register_topic_taxonomy', 20 );

/**
 * Free, offline curriculum topic rules.
 * This classifier makes no external API requests and requires no subscription.
 * Curriculum topic rules.
 */
function bth_cbt_get_topic_rules() {

    return array(

        'mathematics' => array(

            'Algebra' => array(
                'algebra',
                'quadratic',
                'equation',
                'equations',
                'factorize',
                'factorisation',
                'factorization',
                'simultaneous',
                'polynomial',
                'variable',
                'variables',
                'linear equation',
                'inequality',
            ),

            'Geometry' => array(
                'geometry',
                'angle',
                'angles',
                'triangle',
                'triangles',
                'circle',
                'circles',
                'polygon',
                'polygons',
                'parallel',
                'perpendicular',
                'rectangle',
                'square',
                'area',
                'perimeter',
            ),

            'Trigonometry' => array(
                'trigonometry',
                'sine',
                'cosine',
                'tangent',
                'sin',
                'cos',
                'tan',
                'bearing',
                'elevation',
                'depression',
            ),

            'Statistics' => array(
                'statistics',
                'mean',
                'median',
                'mode',
                'frequency',
                'standard deviation',
                'variance',
                'histogram',
                'distribution',
            ),

            'Probability' => array(
                'probability',
                'chance',
                'random',
                'coin',
                'dice',
                'die',
                'outcomes',
            ),

            'Mensuration' => array(
                'mensuration',
                'volume',
                'surface area',
                'capacity',
                'cylinder',
                'cone',
                'sphere',
                'cuboid',
            ),

            'Indices and Logarithms' => array(
                'indices',
                'index',
                'logarithm',
                'logarithms',
                'log',
                'exponent',
                'exponents',
                'powers',
            ),

            'Sets' => array(
                'set theory',
                'sets',
                'union',
                'intersection',
                'subset',
                'complement',
                'venn diagram',
            ),

            'Differentiation' => array(
                'differentiate',
                'differentiation',
                'derivative',
                'derivatives',
        ),

            'Integration' => array(
                'integrate',
                'integration',
                'integral',
                'integrals',
            ),

            'Sequences and Series' => array(
                'sequence',
                'sequences',
                'series',
                'arithmetic progression',
                'geometric progression',
                'common difference',
                'common ratio',
            ),

            'Coordinate Geometry' => array(
                'coordinate',
                'coordinates',
                'gradient',
                'slope',
                'midpoint',
                'distance between points',
                'straight line',
            ),

        ),

        'biology' => array(

            'Cell Biology' => array(
                'cell',
                'cells',
                'cell membrane',
                'cytoplasm',
                'nucleus',
                'mitochondria',
                'organelle',
                'organelles',
            ),

            'Photosynthesis' => array(
                'photosynthesis',
                'chlorophyll',
                'stomata',
                'carbon dioxide',
                'light energy',
                'light intensity',
            ),

            'Respiration' => array(
                'respiration',
                'respiratory',
                'aerobic',
                'anaerobic',
                'glucose',
                'energy release',
            ),

            'Genetics and Heredity' => array(
                'genetics',
                'heredity',
                'gene',
                'genes',
                'chromosome',
                'chromosomes',
                'dna',
                'inheritance',
                'allele',
                'alleles',
                'dominant',
                'recessive',
            ),

            'Ecology' => array(
                'ecology',
                'ecosystem',
                'habitat',
                'population',
                'community',
                'food chain',
                'food web',
                'environment',
                'ecological',
            ),

            'Nutrition' => array(
                'nutrition',
                'nutrient',
                'nutrients',
                'digestion',
                'digestive',
                'food',
                'protein',
                'carbohydrate',
                'vitamin',
            ),

            'Reproduction' => array(
                'reproduction',
                'reproductive',
                'fertilization',
                'fertilisation',
                'ovary',
                'testis',
                'pollination',
                'zygote',
                'embryo',
            ),

            'Transport Systems' => array(
                'transport system',
                'blood',
                'circulation',
                'circulatory',
                'heart',
                'xylem',
                'phloem',
                'transpiration',
            ),

            'Evolution' => array(
                'evolution',
                'natural selection',
                'adaptation',
                'survival',
                'speciation',
            ),

            'Classification' => array(
                'classification',
                'classify',
                'taxonomy',
                'kingdom',
                'species',
                'genus',
                'vertebrate',
                'invertebrate',
            ),

            'Excretion' => array(
                'excretion',
                'excretory',
                'kidney',
                'urea',
                'urine',
            ),

            'Coordination and Control' => array(
                'nervous system',
                'neuron',
                'neurone',
                'hormone',
                'endocrine',
                'reflex',
                'brain',
            ),

        ),

        'physics' => array(

            'Motion' => array(
                'motion',
                'velocity',
                'speed',
                'acceleration',
                'displacement',
                'distance',
                'uniform motion',
            ),

            'Force' => array(
                'force',
                'newton',
                'friction',
                'moment',
                'momentum',
                'impulse',
                'inertia',
            ),

            'Energy' => array(
                'energy',
                'work done',
                'power',
                'kinetic',
                'potential',
                'mechanical energy',
            ),

            'Waves' => array(
                'wave',
                'waves',
                'frequency',
                'wavelength',
                'amplitude',
                'sound',
                'oscillation',
            ),

            'Optics' => array(
                'optics',
                'light',
                'reflection',
                'refraction',
                'lens',
                'mirror',
                'focal length',
            ),

            'Electricity' => array(
                'electricity',
                'electric current',
                'voltage',
                'resistance',
                'ohm',
                'circuit',
                'capacitor',
                'electrical',
            ),

            'Magnetism' => array(
                'magnetism',
                'magnetic',
                'magnet',
                'magnetic field',
                'electromagnet',
            ),

            'Heat and Temperature' => array(
                'heat',
                'temperature',
                'thermal',
                'conduction',
                'convection',
                'radiation',
                'specific heat',
            ),

            'Pressure' => array(
                'pressure',
                'atmospheric pressure',
                'liquid pressure',
                'pascal',
                'density',
            ),

            'Simple Machines' => array(
                'machine',
                'machines',
                'lever',
                'pulley',
                'inclined plane',
                'efficiency',
            ),

            'Atomic Physics' => array(
                'radioactivity',
                'radioactive',
                'nucleus',
                'alpha',
                'beta',
                'gamma',
                'half life',
            ),

        ),

        'chemistry' => array(

            'Atomic Structure' => array(
                'atomic structure',
                'atom',
                'atoms',
                'electron',
                'proton',
                'neutron',
                'atomic number',
                'mass number',
            ),

            'Chemical Bonding' => array(
                'bond',
                'bonding',
                'ionic',
                'covalent',
                'electrovalent',
                'molecule',
                'molecules',
            ),

            'Acids, Bases and Salts' => array(
                'acid',
                'acids',
                'base',
                'bases',
                'salt',
                'salts',
                'neutralization',
                'neutralisation',
                'ph',
                'alkali',
            ),

            'Organic Chemistry' => array(
                'organic chemistry',
                'hydrocarbon',
                'hydrocarbons',
                'alkane',
                'alkene',
                'alkyne',
                'methane',
                'ethane',
                'benzene',
            ),

            'Chemical Reactions' => array(
                'chemical reaction',
                'chemical equation',
                'oxidation',
                'reduction',
                'combustion',
                'decomposition',
                'reactant',
                'product',
            ),

            'Periodic Table' => array(
                'periodic table',
                'period',
                'group',
                'element',
                'elements',
                'metal',
                'nonmetal',
                'non-metal',
            ),

            'Electrochemistry' => array(
                'electrolysis',
                'electrolyte',
                'electrode',
                'anode',
                'cathode',
                'electrochemical',
            ),

            'Chemical Equilibrium' => array(
                'equilibrium',
                'reversible reaction',
                'le chatelier',
                'equilibrium constant',
            ),

            'Gas Laws' => array(
                'gas law',
                'gas laws',
                'boyle',
                'charles',
                'pressure',
                'volume of gas',
            ),

            'Chemical Kinetics' => array(
                'rate of reaction',
                'reaction rate',
                'catalyst',
                'activation energy',
                'kinetics',
            ),

        ),

        'english' => array(

            'Parts of Speech' => array(
                'noun',
                'pronoun',
                'verb',
                'adjective',
                'adverb',
                'preposition',
                'conjunction',
                'interjection',
            ),

            'Grammar' => array(
                'grammar',
                'tense',
                'plural',
                'singular',
                'subject verb agreement',
                'agreement',
                'sentence',
                'clause',
            ),

            'Vocabulary' => array(
                'synonym',
                'synonyms',
                'antonym',
                'antonyms',
                'meaning',
                'opposite',
                'word',
                'phrase',
            ),

            'Comprehension' => array(
                'passage',
                'comprehension',
                'according to the passage',
                'the writer',
                'the author',
            ),

            'Literature' => array(
                'literature',
                'poem',
                'poetry',
                'prose',
                'drama',
                'character',
                'plot',
                'theme',
                'metaphor',
                'simile',
            ),

            'Oral English' => array(
                'phonetics',
                'phonology',
                'pronunciation',
                'vowel',
                'consonant',
                'sound',
                'stress',
                'intonation',
                'syllable',
            ),

            'Punctuation' => array(
                'punctuation',
                'comma',
                'semicolon',
                'colon',
                'apostrophe',
                'quotation mark',
            ),

        ),

        'government' => array(

            'Political Concepts' => array(
                'democracy',
                'political system',
                'sovereignty',
                'legitimacy',
                'power',
                'authority',
            ),

            'Constitution' => array(
                'constitution',
                'constitutional',
                'constitutionalism',
                'amendment',
            ),

            'Political Institutions' => array(
                'legislature',
                'executive',
                'judiciary',
                'parliament',
                'government',
                'president',
                'governor',
            ),

            'Electoral System' => array(
                'election',
                'electoral',
                'voting',
                'ballot',
                'political party',
                'party system',
            ),

            'Citizenship' => array(
                'citizenship',
                'citizen',
                'rights',
                'responsibilities',
                'nationality',
            ),

            'Public Administration' => array(
                'public administration',
                'civil service',
                'bureaucracy',
                'public servant',
            ),

            'International Relations' => array(
                'international relations',
                'foreign policy',
                'diplomacy',
                'united nations',
                'ecowas',
                'au',
            ),

        ),

        'economics' => array(

            'Demand and Supply' => array(
                'demand',
                'supply',
                'equilibrium price',
                'market equilibrium',
            ),

            'Production' => array(
                'production',
                'producer',
                'factors of production',
                'productivity',
            ),

            'National Income' => array(
                'national income',
                'gdp',
                'gross domestic product',
                'gni',
                'gross national income',
            ),

            'Money and Banking' => array(
                'money',
                'bank',
                'banking',
                'central bank',
                'commercial bank',
                'inflation',
            ),

            'Public Finance' => array(
                'tax',
                'taxation',
                'government expenditure',
                'budget',
                'public debt',
            ),

            'International Trade' => array(
                'international trade',
                'export',
                'import',
                'balance of trade',
                'exchange rate',
            ),

            'Population' => array(
                'population',
                'census',
                'demography',
                'birth rate',
                'death rate',
            ),

            'Economic Systems' => array(
                'capitalism',
                'socialism',
                'mixed economy',
                'economic system',
            ),

        ),

    );

}

/**
 * Identify the subject key.
 */
function bth_cbt_get_subject_rule_key( $subject_name ) {

    $subject_name = strtolower( $subject_name );

    $subject_aliases = array(
        'mathematics' => array(
            'mathematics',
            'maths',
            'math',
        ),
        'biology' => array(
            'biology',
        ),
        'physics' => array(
            'physics',
        ),
        'chemistry' => array(
            'chemistry',
        ),
        'english' => array(
            'english',
            'english language',
        ),
        'government' => array(
            'government',
        ),
        'economics' => array(
            'economics',
        ),
    );

    foreach ( $subject_aliases as $key => $aliases ) {

        foreach ( $aliases as $alias ) {

            if ( false !== strpos( $subject_name, $alias ) ) {
                return $key;
            }

        }

    }

    return '';

}

/**
 * Classify a question using free, locally stored curriculum keyword rules. No API key or paid service is used.
 */
function bth_cbt_classify_question_by_rules(
    $subject_name,
    $question,
    $options
) {

    $subject_key = bth_cbt_get_subject_rule_key(
        $subject_name
    );

    $rules = bth_cbt_get_topic_rules();

    if (
        empty( $subject_key ) ||
        empty( $rules[ $subject_key ] )
    ) {
        return false;
    }

    $text = strtolower(
        wp_strip_all_tags(
            $question . ' ' . implode( ' ', $options )
        )
    );

    $best_topic = '';
    $best_score = 0;

    foreach ( $rules[ $subject_key ] as $topic => $keywords ) {

        $score = 0;

        foreach ( $keywords as $keyword ) {

            if ( false !== strpos( $text, strtolower( $keyword ) ) ) {
                $score++;
            }

        }

        if ( $score > $best_score ) {

            $best_score = $score;
            $best_topic = $topic;

        }

    }

    if ( empty( $best_topic ) ) {
        return false;
    }

    return array(
        'topic'  => $best_topic,
        'score'  => $best_score,
        'method' => 'rules',
    );

}

/**
 * Get existing topics assigned to a subject.
 */
function bth_cbt_get_subject_topics( $subject_id ) {

    $topics = wp_get_object_terms(
        $subject_id,
        'bth_topic',
        array(
            'hide_empty' => false,
        )
    );

    if ( is_wp_error( $topics ) ) {
        return array();
    }

    return $topics;

}

/**
 * Get an existing topic or create it.
 */
function bth_cbt_get_or_create_topic(
    $topic_name,
    $subject_id,
    $parent_id = 0
) {

    $existing_topics = bth_cbt_get_subject_topics(
        $subject_id
    );

    foreach ( $existing_topics as $topic ) {

        if (
            strtolower( $topic->name ) === strtolower( $topic_name ) &&
            absint( $topic->parent ) === absint( $parent_id )
        ) {
            return absint( $topic->term_id );
        }

    }

    $term = wp_insert_term(
        $topic_name,
        'bth_topic',
        array(
            'parent' => absint( $parent_id ),
        )
    );

    if ( is_wp_error( $term ) ) {

        if ( 'term_exists' === $term->get_error_code() ) {

            return absint(
                $term->get_error_data()
            );

        }

        return 0;

    }

    return absint( $term['term_id'] );

}

/**
 * Automatically classify a question using free rules.
 */
function bth_cbt_classify_question_topic( $post_id ) {

    if (
        'bth_question' !== get_post_type( $post_id ) ||
        wp_is_post_revision( $post_id ) ||
        wp_is_post_autosave( $post_id )
    ) {
        return;
    }

    $subject_id = absint(
        get_post_meta(
            $post_id,
            '_bth_cbt_subject',
            true
        )
    );

    if ( ! $subject_id ) {
        return;
    }

    $subject = get_post( $subject_id );

    if (
        ! $subject ||
        'bth_subject' !== $subject->post_type
    ) {
        return;
    }

    $question = get_post_field(
        'post_content',
        $post_id
    );

    $options = array(
        get_post_meta( $post_id, '_bth_cbt_option_a', true ),
        get_post_meta( $post_id, '_bth_cbt_option_b', true ),
        get_post_meta( $post_id, '_bth_cbt_option_c', true ),
        get_post_meta( $post_id, '_bth_cbt_option_d', true ),
        get_post_meta( $post_id, '_bth_cbt_option_e', true ),
    );

    if ( empty( $question ) ) {
        return;
    }

    $question_data = array(
        'subject'  => $subject->post_title,
        'question' => $question,
        'options'  => $options,
    );

    $question_hash = md5(
        wp_json_encode( $question_data )
    );

    $previous_hash = get_post_meta(
        $post_id,
        '_bth_cbt_classification_hash',
        true
    );

    if ( $question_hash === $previous_hash ) {
        return;
    }

    $classification = bth_cbt_classify_question_by_rules(
        $subject->post_title,
        $question,
        $options
    );

    if ( ! $classification ) {

        update_post_meta(
            $post_id,
            '_bth_cbt_topic_status',
            'needs_review'
        );

        update_post_meta(
            $post_id,
            '_bth_cbt_classification_hash',
            $question_hash
        );

        return;
    }

    $topic_id = bth_cbt_get_or_create_topic(
        $classification['topic'],
        $subject_id
    );

    if ( ! $topic_id ) {
        return;
    }

    wp_set_object_terms(
        $subject_id,
        array( $topic_id ),
        'bth_topic',
        true
    );

    wp_set_object_terms(
        $post_id,
        array( $topic_id ),
        'bth_topic',
        false
    );

    update_post_meta(
        $post_id,
        '_bth_cbt_topic_status',
        'classified'
    );

    update_post_meta(
        $post_id,
        '_bth_cbt_classification_method',
        'rules'
    );

    update_post_meta(
        $post_id,
        '_bth_cbt_classification_hash',
        $question_hash
    );

}

/**
 * Run classification after question details are saved.
 */
add_action(
    'save_post_bth_question',
    'bth_cbt_classify_question_topic',
    20
);