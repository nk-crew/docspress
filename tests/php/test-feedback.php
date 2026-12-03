<?php
/**
 * Reader feedback: 2.x votes and suggestions, the stored entries, the inbox and personal data.
 *
 * @package docspress
 */

// phpcs:disable

require_once '/wordpress/wp-content/plugins/docspress/includes/class-ajax.php';

/**
 * Call a 2.x admin-ajax action as a visitor. Returns the decoded JSON reply.
 */
function docspress_ajax( $action, $post ) {
    $die = function () {
        return function () {
            throw new RuntimeException( 'ajax-done' );
        };
    };
    add_filter( 'wp_doing_ajax', '__return_true' );
    add_filter( 'wp_die_ajax_handler', $die );
    wp_set_current_user( 0 );
    $_POST    = $post + array( '_wpnonce' => wp_create_nonce( 'docspress-ajax' ) );
    $_REQUEST = $_POST;
    ob_start();
    try {
        @do_action( "wp_ajax_nopriv_$action" );
    } catch ( RuntimeException $e ) {
        if ( 'ajax-done' !== $e->getMessage() ) {
            throw $e;
        }
    } finally {
        $output = ob_get_clean();
        remove_filter( 'wp_doing_ajax', '__return_true' );
        remove_filter( 'wp_die_ajax_handler', $die );
        $_POST    = array();
        $_REQUEST = array();
    }

    return json_decode( $output, true );
}

/**
 * Collect the emails WordPress would send while the callback runs.
 */
function docspress_mails( $callback ) {
    $mails   = array();
    $capture = function ( $short, $atts ) use ( &$mails ) {
        $mails[] = $atts;
        return true;
    };
    add_filter( 'pre_wp_mail', $capture, 10, 2 );
    try {
        $callback();
    } finally {
        remove_filter( 'pre_wp_mail', $capture, 10 );
    }

    return $mails;
}


/**
 * Call a feedback route as a user. Returns array( status, data ).
 */
function docspress_feedback_rest( $method, $route, $params = array(), $user_id = 0 ) {
    wp_set_current_user( $user_id );
    $request = new WP_REST_Request( $method, '/docspress/v1/feedback' . $route );
    if ( 'GET' === $method ) {
        $request->set_query_params( $params );
    } else {
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( $params ) );
    }
    $response = rest_do_request( $request );
    wp_set_current_user( 0 );

    return array( $response->get_status(), $response->get_data() );
}

function docspress_feedback_article( $title ) {
    return docspress_doc( $title, docspress_doc( "$title Collection", docspress_doc( "$title Documentation" ) ) );
}

function docspress_feedback_ids( $article ) {
    return get_posts(
        array(
            'post_type'      => 'docspress_feedback',
            'post_status'    => 'any',
            'post_parent'    => $article,
            'fields'         => 'ids',
            'posts_per_page' => -1,
            'orderby'        => 'ID',
            'order'          => 'ASC',
        )
    );
}

/**
 * Every stored value of an entry: its post fields and all of its meta.
 */
function docspress_feedback_stored( $id ) {
    global $wpdb;
    $post = (array) get_post( $id );
    $meta = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT( meta_key, '=', meta_value ) FROM {$wpdb->postmeta} WHERE post_id = %d", $id ) );

    return implode( "\n", array_merge( array_map( 'strval', $post ), $meta ) );
}

// Each test sends from its own address, so the per-client limit of one test does not reach the next.
function docspress_feedback_client( $ip ) {
    $_SERVER['REMOTE_ADDR'] = $ip;
}

docspress_test(
    'a 2.x vote adds to the article counter',
    function () {
        $documentation = docspress_doc( 'Vote Documentation' );
        $article = docspress_doc( 'Vote Article', docspress_doc( 'Vote Collection', $documentation ) );
        update_post_meta( $article, 'positive', '4' );

        $reply = docspress_ajax( 'docspress_ajax_feedback', array( 'post_id' => $article, 'type' => 'positive' ) );

        docspress_same( true, $reply['success'], 'vote reply' );
        docspress_same( '5', get_post_meta( $article, 'positive', true ), 'positive counter' );
        docspress_same( '', get_post_meta( $article, 'negative', true ), 'negative counter untouched' );
    }
);

docspress_test(
    'a 2.x suggestion is emailed with the article and the text',
    function () {
        docspress_feedback_client( '198.51.100.7' );
        $article = docspress_doc( 'Mail Article', docspress_doc( 'Mail Collection', docspress_doc( 'Mail Documentation' ) ) );

        $reply = null;
        $mails = docspress_mails(
            function () use ( $article, &$reply ) {
                $reply = docspress_ajax(
                    'docspress_ajax_feedback_suggestion',
                    array(
                        'post_id'       => $article,
                        'feedback_type' => 'negative',
                        'suggestion'    => 'The install step is missing a screenshot.',
                        'from'          => 'reader@example.test',
                    )
                );
            }
        );

        docspress_same( true, $reply['success'], 'suggestion reply' );
        docspress_same( 1, count( $mails ), 'one email' );
        docspress_assert( false !== strpos( $mails[0]['message'], 'The install step is missing a screenshot.' ), 'email carries the text' );
        docspress_assert( false !== strpos( $mails[0]['message'], 'Mail Article' ), 'email names the article' );
        docspress_assert( false === strpos( $mails[0]['message'], '198.51.100.7' ), 'email carries no IP' );

        $ids = docspress_feedback_ids( $article );
        docspress_same( 1, count( $ids ), 'the suggestion is saved as one entry' );
        docspress_same( 'The install step is missing a screenshot.', get_post_field( 'post_content', $ids[0] ), 'entry text' );
        docspress_same( 'reader@example.test', get_post_meta( $ids[0], '_docspress_feedback_email', true ), 'an email typed in the 2.x field is kept as the email' );
        docspress_same( 'negative', get_post_meta( $ids[0], '_docspress_feedback_vote', true ), 'entry vote' );
        docspress_same( 'new', get_post_meta( $ids[0], '_docspress_feedback_status', true ), 'entry starts as new' );
        docspress_same( 'private', get_post_status( $ids[0] ), 'entry is not public' );
    }
);


docspress_test(
    'the help-center form sends name and email as typed',
    function () {
        docspress_feedback_client( '203.0.113.19' );
        $article = docspress_feedback_article( 'Block Article' );
        $reply   = docspress_ajax( 'docspress_ajax_feedback_suggestion', array( 'post_id' => $article, 'feedback_type' => 'negative', 'suggestion' => 'From the block.', 'name' => 'Bea Block', 'email' => 'bea@example.test' ) );
        $ids     = docspress_feedback_ids( $article );

        docspress_same( true, $reply['success'], 'reply' );
        docspress_same( 'Bea Block', get_post_meta( $ids[0], '_docspress_feedback_name', true ), 'name' );
        docspress_same( 'bea@example.test', get_post_meta( $ids[0], '_docspress_feedback_email', true ), 'email' );
    }
);

docspress_test(
    'feedback with a name and an email is stored once, without the IP, and a repeat adds nothing',
    function () {
        docspress_feedback_client( '203.0.113.9' );
        $article = docspress_feedback_article( 'Once Article' );
        $params  = array(
            'article' => $article,
            'vote'    => 'negative',
            'comment' => "Step 2 says \"Save\", the button reads Apply.",
            'name'    => 'Rae Reader',
            'email'   => 'Rae@Example.TEST',
        );

        list( $status, $data ) = docspress_feedback_rest( 'POST', '', $params );
        docspress_same( 200, $status, 'submit status' );
        docspress_same( 'Thank you for suggestions!', $data['message'], 'submit message' );
        list( $status ) = docspress_feedback_rest( 'POST', '', $params );
        docspress_same( 200, $status, 'repeat status' );

        $ids = docspress_feedback_ids( $article );
        docspress_same( 1, count( $ids ), 'one entry after two identical submits' );
        docspress_same( 'Step 2 says "Save", the button reads Apply.', get_post_field( 'post_content', $ids[0] ), 'text keeps its quotes' );
        docspress_same( 'Rae Reader', get_post_meta( $ids[0], '_docspress_feedback_name', true ), 'name' );
        docspress_same( 'rae@example.test', get_post_meta( $ids[0], '_docspress_feedback_email', true ), 'email' );
        docspress_same( 0, (int) get_post_field( 'post_author', $ids[0] ), 'no author' );
        docspress_assert( false === strpos( docspress_feedback_stored( $ids[0] ), '203.0.113.9' ), 'no stored value holds the IP' );

        docspress_feedback_rest( 'POST', '', array_merge( $params, array( 'comment' => 'Another thought.' ) ) );
        docspress_same( 2, count( docspress_feedback_ids( $article ) ), 'a different comment is a new entry' );
    }
);

docspress_test(
    'name and email are stored only when typed, also for a signed-in reader',
    function () {
        docspress_feedback_client( '203.0.113.10' );
        $article = docspress_feedback_article( 'Anonymous Article' );

        wp_set_current_user( docspress_user( 'subscriber' ) );
        $result = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'No name here.' ) );
        wp_set_current_user( 0 );

        docspress_same( true, $result['created'], 'created' );
        docspress_same( array(), get_post_meta( $result['id'], '_docspress_feedback_name' ), 'no name meta' );
        docspress_same( array(), get_post_meta( $result['id'], '_docspress_feedback_email' ), 'no email meta' );
        docspress_assert( false === strpos( docspress_feedback_stored( $result['id'] ), 'test-subscriber' ), 'the account email is not stored' );
    }
);

docspress_test(
    'the new-feedback email follows the setting',
    function () {
        docspress_feedback_client( '203.0.113.11' );
        $article = docspress_feedback_article( 'Setting Article' );
        $send    = function ( $text ) use ( $article ) {
            return docspress_mails(
                function () use ( $article, $text ) {
                    DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => $text ) );
                }
            );
        };

        delete_option( 'docspress_v3_single' );
        docspress_same( 1, count( $send( 'With the 2.x settings.' ) ), 'a site with no saved setting emails, as 2.x did' );

        update_option( 'docspress_v3_single', array( 'feedback_email' => 'off' ) );
        docspress_same( 0, count( $send( 'With emails off.' ) ), 'no email when the setting is off' );

        update_option( 'docspress_v3_single', array( 'feedback_email' => 'on' ) );
        docspress_same( 1, count( $send( 'With emails on.' ) ), 'an email when the setting is on' );
        delete_option( 'docspress_v3_single' );

        docspress_same( 3, count( docspress_feedback_ids( $article ) ), 'every comment is saved either way' );
    }
);

docspress_test(
    'bots, bad emails, empty comments, hidden articles and too many submits save nothing',
    function () {
        docspress_feedback_client( '203.0.113.12' );
        $article = docspress_feedback_article( 'Guard Article' );
        $draft   = docspress_doc( 'Guard Draft', 0, 0, 'draft' );

        list( $status ) = docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Buy now', 'website' => 'http://spam.example' ) );
        docspress_same( 200, $status, 'a bot gets the usual answer' );

        list( $status, $data ) = docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Hi', 'email' => 'not-an-email' ) );
        docspress_same( 400, $status, 'a bad email is refused' );
        docspress_same( 'Enter a valid email address or leave it empty.', $data['message'], 'bad email message' );

        list( $status ) = docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => '   ' ) );
        docspress_same( 400, $status, 'an empty comment is refused' );

        list( $status ) = docspress_feedback_rest( 'POST', '', array( 'article' => $draft, 'comment' => 'Peek' ) );
        docspress_same( 400, $status, 'a draft takes no feedback from a visitor' );

        docspress_same( array(), docspress_feedback_ids( $article ), 'nothing saved' );

        $limit = function () {
            return array( 'per_client' => 2, 'client_window' => 600, 'per_day' => 50 );
        };
        add_filter( 'docspress_suggestion_limits', $limit );
        docspress_feedback_client( '203.0.113.13' );
        docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'One' ) );
        docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'One' ) );
        docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Two' ) );
        list( $status ) = docspress_feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Three' ) );
        remove_filter( 'docspress_suggestion_limits', $limit );

        docspress_same( 429, $status, 'the third new comment from one client is refused' );
        docspress_same( 2, count( docspress_feedback_ids( $article ) ), 'a repeat does not use up the limit' );
    }
);

docspress_test(
    'personal-data export and erase find feedback by email',
    function () {
        docspress_feedback_client( '203.0.113.14' );
        $article = docspress_feedback_article( 'Privacy Article' );
        $mine    = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'Mine.', 'name' => 'Pat', 'email' => 'pat@example.test' ) );
        $other   = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'Not mine.', 'email' => 'sam@example.test' ) );

        $exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
        $export    = call_user_func( $exporters['docspress-feedback']['callback'], 'PAT@example.test', 1 );
        docspress_same( true, $export['done'], 'export done' );
        docspress_same( 1, count( $export['data'] ), 'one item for this email' );
        $values = wp_list_pluck( $export['data'][0]['data'], 'value', 'name' );
        docspress_same( 'Mine.', $values['Comment'], 'exported comment' );
        docspress_same( 'Pat', $values['Name'], 'exported name' );
        docspress_same( 'pat@example.test', $values['Email'], 'exported email' );
        docspress_assert( 0 === strpos( $values['Article'], 'Privacy Article http' ), 'exported article with its address' );

        $erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
        $erased  = call_user_func( $erasers['docspress-feedback']['callback'], 'pat@example.test', 1 );
        docspress_same( true, $erased['items_removed'], 'erase reports removal' );
        docspress_same( true, $erased['done'], 'erase done' );
        docspress_same( null, get_post( $mine['id'] ), 'the entry is gone' );
        docspress_assert( null !== get_post( $other['id'] ), 'another email keeps its entry' );

        $again = call_user_func( $erasers['docspress-feedback']['callback'], 'pat@example.test', 1 );
        docspress_same( false, $again['items_removed'], 'a second erase finds nothing' );
    }
);

docspress_test(
    'only roles that manage docs open the inbox',
    function () {
        foreach ( array( 'administrator' => 200, 'editor' => 200, 'docspress_manager' => 200, 'author' => 403, 'contributor' => 403, 'subscriber' => 403 ) as $role => $expected ) {
            list( $status ) = docspress_feedback_rest( 'GET', '', array(), docspress_user( $role ) );
            docspress_same( $expected, $status, "$role list status" );
        }
        list( $status ) = docspress_feedback_rest( 'GET', '' );
        docspress_same( 401, $status, 'a visitor cannot list feedback' );
    }
);

docspress_test(
    'the inbox filters by status, article and answer, and records each change once',
    function () {
        docspress_feedback_client( '203.0.113.15' );
        $editor = docspress_user( 'editor' );
        $a1     = docspress_feedback_article( 'Inbox One' );
        $a2     = docspress_feedback_article( 'Inbox Two' );
        $f1     = DocsPress_Feedback::submit( array( 'article' => $a1, 'vote' => 'negative', 'comment' => 'Inbox first.' ) );
        $f2     = DocsPress_Feedback::submit( array( 'article' => $a2, 'vote' => 'positive', 'comment' => 'Inbox second.' ) );

        list( , $list ) = docspress_feedback_rest( 'GET', '', array( 'article' => $a1 ), $editor );
        docspress_same( array( 'Inbox first.' ), wp_list_pluck( $list['items'], 'comment' ), 'article filter' );
        docspress_same( get_permalink( $a1 ), $list['items'][0]['article']['link'], 'entry links to its article' );
        docspress_assert( in_array( 'Inbox One', wp_list_pluck( $list['articles'], 'title' ), true ), 'article choices' );

        list( , $list ) = docspress_feedback_rest( 'GET', '', array( 'vote' => 'positive', 'search' => 'Inbox' ), $editor );
        docspress_same( array( 'Inbox second.' ), wp_list_pluck( $list['items'], 'comment' ), 'answer filter' );

        list( $status, $entry ) = docspress_feedback_rest( 'POST', "/{$f1['id']}", array( 'status' => 'in-progress', 'assignee' => $editor ), $editor );
        docspress_same( 200, $status, 'update status' );
        docspress_same( 'in-progress', $entry['status'], 'status changed' );
        docspress_same( $editor, $entry['assignee']['id'], 'assignee changed' );
        docspress_same( array( 'status', 'assignee' ), wp_list_pluck( $entry['history'], 'type' ), 'two history rows' );

        list( , $entry ) = docspress_feedback_rest( 'POST', "/{$f1['id']}", array( 'status' => 'in-progress', 'assignee' => $editor ), $editor );
        docspress_same( 2, count( $entry['history'] ), 'setting the same values adds no history' );

        list( , $list ) = docspress_feedback_rest( 'GET', '', array( 'status' => 'in-progress' ), $editor );
        docspress_same( array( $f1['id'] ), wp_list_pluck( $list['items'], 'id' ), 'status filter' );
        docspress_assert( $list['counts']['in-progress'] >= 1 && $list['counts']['all'] >= 2, 'counts per status' );

        list( $status ) = docspress_feedback_rest( 'POST', "/{$f1['id']}", array( 'assignee' => docspress_user( 'author' ) ), $editor );
        docspress_same( 400, $status, 'an author cannot be assigned' );

        list( , $entry ) = docspress_feedback_rest( 'POST', "/{$f1['id']}", array( 'assignee' => 0 ), $editor );
        docspress_same( null, $entry['assignee'], 'assignee removed' );

        list( , $entry ) = docspress_feedback_rest( 'POST', "/{$f1['id']}/notes", array( 'text' => 'Asked the reader for a screenshot.', 'request_id' => 'note-request-0001' ), $editor );
        docspress_feedback_rest( 'POST', "/{$f1['id']}/notes", array( 'text' => 'Asked the reader for a screenshot.', 'request_id' => 'note-request-0001' ), $editor );
        list( , $entry ) = docspress_feedback_rest( 'GET', "/{$f1['id']}", array(), $editor );
        list( , $entry ) = docspress_feedback_rest( 'GET', "/{$f1['id']}", array(), $editor );
        $notes = wp_list_filter( $entry['history'], array( 'type' => 'note' ) );
        $unassigned = wp_list_filter( $entry['history'], array( 'type' => 'assignee' ) );
        docspress_same( '', end( $unassigned )['value'], 'removing the assignee reads as a removal' );
        docspress_same( 1, count( $notes ), 'a repeated note request adds one note' );
        docspress_same( 'Asked the reader for a screenshot.', array_values( $notes )[0]['value'], 'note text' );

        list( $status ) = docspress_feedback_rest( 'POST', "/{$f2['id']}", array( 'status' => 'resolved' ), docspress_user( 'author' ) );
        docspress_same( 403, $status, 'an author cannot change feedback' );
    }
);

docspress_test(
    'comments and notes keep what was typed, code and encoded addresses included',
    function () {
        docspress_feedback_client( '203.0.113.16' );
        $article = docspress_feedback_article( 'Literal Article' );
        $text    = "If a < b the sample breaks.\nThe <Button> prop is wrong; see /a%20b and 100%ab.";
        $result  = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => $text ) );

        docspress_same( $text, get_post_field( 'post_content', $result['id'] ), 'stored as typed' );

        list( , $entry ) = docspress_feedback_rest( 'POST', "/{$result['id']}/notes", array( 'text' => 'check if x < y and <b>' ), docspress_user( 'editor' ) );
        docspress_same( 'check if x < y and <b>', $entry['history'][0]['value'], 'note as typed' );
        docspress_same( $text, $entry['comment'], 'inbox returns the text as typed' );

        $exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
        DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => "Use <Button>\x07 here.", 'email' => 'literal@example.test' ) );
        $export = call_user_func( $exporters['docspress-feedback']['callback'], 'literal@example.test', 1 );
        $values = wp_list_pluck( $export['data'][0]['data'], 'value', 'name' );
        docspress_same( 'Use &lt;Button&gt; here.', $values['Comment'], 'the export report shows the text, without control characters' );
    }
);

docspress_test(
    'the inbox hides an article the user cannot read and keeps a deleted assignee in the history',
    function () {
        docspress_feedback_client( '203.0.113.17' );
        $editor  = docspress_user( 'editor' );
        $article = docspress_feedback_article( 'Hidden Article' );
        $result  = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'About a private page.' ) );
        wp_update_post( array( 'ID' => $article, 'post_status' => 'private', 'post_author' => 1 ) );

        add_role( 'feedback_triage', 'Feedback triage', array( 'read' => true, 'edit_docs' => true, 'edit_others_docs' => true ) );
        $triage = wp_insert_user( array( 'user_login' => 'test-triage', 'user_pass' => wp_generate_password(), 'role' => 'feedback_triage' ) );

        list( , $entry ) = docspress_feedback_rest( 'GET', "/{$result['id']}", array(), $triage );
        docspress_same( null, $entry['article'], 'no private article title for a user who cannot read it' );
        list( , $entry ) = docspress_feedback_rest( 'GET', "/{$result['id']}", array(), $editor );
        docspress_assert( false !== strpos( $entry['article']['title'], 'Hidden Article' ), 'an editor still sees it' );

        $gone = wp_insert_user( array( 'user_login' => 'test-gone', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'display_name' => 'Gone Editor' ) );
        docspress_feedback_rest( 'POST', "/{$result['id']}", array( 'assignee' => $gone ), $editor );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $gone );
        list( , $entry ) = docspress_feedback_rest( 'GET', "/{$result['id']}", array(), $editor );
        $last = wp_list_filter( $entry['history'], array( 'type' => 'assignee' ) );
        docspress_same( 'a deleted user', array_values( $last )[0]['value'], 'history keeps that it was assigned' );
        remove_role( 'feedback_triage' );
    }
);

docspress_test(
    'the eraser reports entries it could not delete and does not loop on a full page of them',
    function () {
        $article = docspress_feedback_article( 'Kept Article' );
        for ( $i = 0; $i < DocsPress_Feedback_Privacy::PER_PAGE; $i++ ) {
            wp_insert_post( array( 'post_type' => 'docspress_feedback', 'post_status' => 'private', 'post_parent' => $article, 'post_content' => "Kept $i.", 'meta_input' => array( '_docspress_feedback_email' => 'kept@example.test' ) ) );
        }
        $block = function () {
            return false;
        };
        add_filter( 'pre_delete_post', $block );
        $erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
        $erased  = call_user_func( $erasers['docspress-feedback']['callback'], 'kept@example.test', 1 );
        remove_filter( 'pre_delete_post', $block );

        docspress_same( false, $erased['items_removed'], 'nothing removed' );
        docspress_same( true, $erased['items_retained'], 'retained reported' );
        docspress_same( true, $erased['done'], 'a full page that deletes nothing is done, so the tool stops asking' );
    }
);
