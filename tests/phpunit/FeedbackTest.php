<?php
/**
 * Reader feedback: 2.x votes and suggestions, the stored entries, the inbox and personal data.
 *
 * @package docspress
 */

// phpcs:disable

class FeedbackTest extends DocsPress_TestCase {
    /**
     * Call a 2.x admin-ajax action as a visitor. Returns the decoded JSON reply.
     */
    private static function ajax( $action, $post ) {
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
    private static function mails( $callback ) {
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
    private static function feedback_rest( $method, $route, $params = array(), $user_id = 0 ) {
        return self::dispatch( $method, '/docspress/v1/feedback' . $route, $params, $user_id );
    }

    private static function feedback_article( $title ) {
        return self::doc( $title, self::doc( "$title Collection", self::doc( "$title Documentation" ) ) );
    }

    private static function feedback_ids( $article ) {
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
    private static function feedback_stored( $id ) {
        global $wpdb;
        $post = (array) get_post( $id );
        $meta = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT( meta_key, '=', meta_value ) FROM {$wpdb->postmeta} WHERE post_id = %d", $id ) );

        return implode( "\n", array_merge( array_map( 'strval', $post ), $meta ) );
    }

    // Each test sends from its own address, so the per-client limit of one test does not reach the next.
    private static function feedback_client( $ip ) {
        $_SERVER['REMOTE_ADDR'] = $ip;
    }

    public function test_a_2_x_vote_adds_to_the_article_counter() {
        $documentation = self::doc( 'Vote Documentation' );
        $article = self::doc( 'Vote Article', self::doc( 'Vote Collection', $documentation ) );
        update_post_meta( $article, 'positive', '4' );

        $reply = self::ajax( 'docspress_ajax_feedback', array( 'post_id' => $article, 'type' => 'positive' ) );

        $this->assertSame( true, $reply['success'], 'vote reply' );
        $this->assertSame( '5', get_post_meta( $article, 'positive', true ), 'positive counter' );
        $this->assertSame( '', get_post_meta( $article, 'negative', true ), 'negative counter untouched' );
    }

    public function test_a_2_x_suggestion_is_emailed_with_the_article_and_the_text() {
        self::feedback_client( '198.51.100.7' );
        $article = self::doc( 'Mail Article', self::doc( 'Mail Collection', self::doc( 'Mail Documentation' ) ) );

        $reply = null;
        $mails = self::mails(
            function () use ( $article, &$reply ) {
                $reply = self::ajax(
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

        $this->assertSame( true, $reply['success'], 'suggestion reply' );
        $this->assertSame( 1, count( $mails ), 'one email' );
        $this->assertTrue( false !== strpos( $mails[0]['message'], 'The install step is missing a screenshot.' ), 'email carries the text' );
        $this->assertTrue( false !== strpos( $mails[0]['message'], 'Mail Article' ), 'email names the article' );
        $this->assertTrue( false === strpos( $mails[0]['message'], '198.51.100.7' ), 'email carries no IP' );

        $ids = self::feedback_ids( $article );
        $this->assertSame( 1, count( $ids ), 'the suggestion is saved as one entry' );
        $this->assertSame( 'The install step is missing a screenshot.', get_post_field( 'post_content', $ids[0] ), 'entry text' );
        $this->assertSame( 'reader@example.test', get_post_meta( $ids[0], '_docspress_feedback_email', true ), 'an email typed in the 2.x field is kept as the email' );
        $this->assertSame( 'negative', get_post_meta( $ids[0], '_docspress_feedback_vote', true ), 'entry vote' );
        $this->assertSame( 'new', get_post_meta( $ids[0], '_docspress_feedback_status', true ), 'entry starts as new' );
        $this->assertSame( 'private', get_post_status( $ids[0] ), 'entry is not public' );
    }

    public function test_the_help_center_form_sends_name_and_email_as_typed() {
        self::feedback_client( '203.0.113.19' );
        $article = self::feedback_article( 'Block Article' );
        $reply   = self::ajax( 'docspress_ajax_feedback_suggestion', array( 'post_id' => $article, 'feedback_type' => 'negative', 'suggestion' => 'From the block.', 'name' => 'Bea Block', 'email' => 'bea@example.test' ) );
        $ids     = self::feedback_ids( $article );

        $this->assertSame( true, $reply['success'], 'reply' );
        $this->assertSame( 'Bea Block', get_post_meta( $ids[0], '_docspress_feedback_name', true ), 'name' );
        $this->assertSame( 'bea@example.test', get_post_meta( $ids[0], '_docspress_feedback_email', true ), 'email' );
    }

    public function test_feedback_with_a_name_and_an_email_is_stored_once_without_the_ip_and_a_repeat_adds_nothing() {
        self::feedback_client( '203.0.113.9' );
        $article = self::feedback_article( 'Once Article' );
        $params  = array(
            'article' => $article,
            'vote'    => 'negative',
            'comment' => "Step 2 says \"Save\", the button reads Apply.",
            'name'    => 'Rae Reader',
            'email'   => 'Rae@Example.TEST',
        );

        list( $status, $data ) = self::feedback_rest( 'POST', '', $params );
        $this->assertSame( 200, $status, 'submit status' );
        $this->assertSame( 'Thank you for suggestions!', $data['message'], 'submit message' );
        list( $status ) = self::feedback_rest( 'POST', '', $params );
        $this->assertSame( 200, $status, 'repeat status' );

        $ids = self::feedback_ids( $article );
        $this->assertSame( 1, count( $ids ), 'one entry after two identical submits' );
        $this->assertSame( 'Step 2 says "Save", the button reads Apply.', get_post_field( 'post_content', $ids[0] ), 'text keeps its quotes' );
        $this->assertSame( 'Rae Reader', get_post_meta( $ids[0], '_docspress_feedback_name', true ), 'name' );
        $this->assertSame( 'rae@example.test', get_post_meta( $ids[0], '_docspress_feedback_email', true ), 'email' );
        $this->assertSame( 0, (int) get_post_field( 'post_author', $ids[0] ), 'no author' );
        $this->assertTrue( false === strpos( self::feedback_stored( $ids[0] ), '203.0.113.9' ), 'no stored value holds the IP' );

        self::feedback_rest( 'POST', '', array_merge( $params, array( 'comment' => 'Another thought.' ) ) );
        $this->assertSame( 2, count( self::feedback_ids( $article ) ), 'a different comment is a new entry' );
    }

    public function test_name_and_email_are_stored_only_when_typed_also_for_a_signed_in_reader() {
        self::feedback_client( '203.0.113.10' );
        $article = self::feedback_article( 'Anonymous Article' );

        wp_set_current_user( self::user( 'subscriber' ) );
        $result = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'No name here.' ) );
        wp_set_current_user( 0 );

        $this->assertSame( true, $result['created'], 'created' );
        $this->assertSame( array(), get_post_meta( $result['id'], '_docspress_feedback_name' ), 'no name meta' );
        $this->assertSame( array(), get_post_meta( $result['id'], '_docspress_feedback_email' ), 'no email meta' );
        $this->assertTrue( false === strpos( self::feedback_stored( $result['id'] ), 'test-subscriber' ), 'the account email is not stored' );
    }

    public function test_the_new_feedback_email_follows_the_setting() {
        self::feedback_client( '203.0.113.11' );
        $article = self::feedback_article( 'Setting Article' );
        $send    = function ( $text ) use ( $article ) {
            return self::mails(
                function () use ( $article, $text ) {
                    DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => $text ) );
                }
            );
        };

        delete_option( 'docspress_v3_single' );
        $this->assertSame( 1, count( $send( 'With the 2.x settings.' ) ), 'a site with no saved setting emails, as 2.x did' );

        update_option( 'docspress_v3_single', array( 'feedback_email' => 'off' ) );
        $this->assertSame( 0, count( $send( 'With emails off.' ) ), 'no email when the setting is off' );

        update_option( 'docspress_v3_single', array( 'feedback_email' => 'on' ) );
        $this->assertSame( 1, count( $send( 'With emails on.' ) ), 'an email when the setting is on' );
        delete_option( 'docspress_v3_single' );

        $this->assertSame( 3, count( self::feedback_ids( $article ) ), 'every comment is saved either way' );
    }

    public function test_bots_bad_emails_empty_comments_hidden_articles_and_too_many_submits_save_nothing() {
        self::feedback_client( '203.0.113.12' );
        $article = self::feedback_article( 'Guard Article' );
        $draft   = self::doc( 'Guard Draft', 0, 0, 'draft' );

        list( $status ) = self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Buy now', 'website' => 'http://spam.example' ) );
        $this->assertSame( 200, $status, 'a bot gets the usual answer' );

        list( $status, $data ) = self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Hi', 'email' => 'not-an-email' ) );
        $this->assertSame( 400, $status, 'a bad email is refused' );
        $this->assertSame( 'Enter a valid email address or leave it empty.', $data['message'], 'bad email message' );

        list( $status ) = self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => '   ' ) );
        $this->assertSame( 400, $status, 'an empty comment is refused' );

        list( $status ) = self::feedback_rest( 'POST', '', array( 'article' => $draft, 'comment' => 'Peek' ) );
        $this->assertSame( 400, $status, 'a draft takes no feedback from a visitor' );

        $this->assertSame( array(), self::feedback_ids( $article ), 'nothing saved' );

        $limit = function () {
            return array( 'per_client' => 2, 'client_window' => 600, 'per_day' => 50 );
        };
        add_filter( 'docspress_suggestion_limits', $limit );
        self::feedback_client( '203.0.113.13' );
        self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'One' ) );
        self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'One' ) );
        self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Two' ) );
        list( $status ) = self::feedback_rest( 'POST', '', array( 'article' => $article, 'comment' => 'Three' ) );
        remove_filter( 'docspress_suggestion_limits', $limit );

        $this->assertSame( 429, $status, 'the third new comment from one client is refused' );
        $this->assertSame( 2, count( self::feedback_ids( $article ) ), 'a repeat does not use up the limit' );
    }

    public function test_personal_data_export_and_erase_find_feedback_by_email() {
        self::feedback_client( '203.0.113.14' );
        $article = self::feedback_article( 'Privacy Article' );
        $mine    = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'Mine.', 'name' => 'Pat', 'email' => 'pat@example.test' ) );
        $other   = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'Not mine.', 'email' => 'sam@example.test' ) );

        $exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
        $export    = call_user_func( $exporters['docspress-feedback']['callback'], 'PAT@example.test', 1 );
        $this->assertSame( true, $export['done'], 'export done' );
        $this->assertSame( 1, count( $export['data'] ), 'one item for this email' );
        $values = wp_list_pluck( $export['data'][0]['data'], 'value', 'name' );
        $this->assertSame( 'Mine.', $values['Comment'], 'exported comment' );
        $this->assertSame( 'Pat', $values['Name'], 'exported name' );
        $this->assertSame( 'pat@example.test', $values['Email'], 'exported email' );
        $this->assertTrue( 0 === strpos( $values['Article'], 'Privacy Article http' ), 'exported article with its address' );

        $erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
        $erased  = call_user_func( $erasers['docspress-feedback']['callback'], 'pat@example.test', 1 );
        $this->assertSame( true, $erased['items_removed'], 'erase reports removal' );
        $this->assertSame( true, $erased['done'], 'erase done' );
        $this->assertSame( null, get_post( $mine['id'] ), 'the entry is gone' );
        $this->assertTrue( null !== get_post( $other['id'] ), 'another email keeps its entry' );

        $again = call_user_func( $erasers['docspress-feedback']['callback'], 'pat@example.test', 1 );
        $this->assertSame( false, $again['items_removed'], 'a second erase finds nothing' );
    }

    public function test_only_roles_that_manage_docs_open_the_inbox() {
        foreach ( array( 'administrator' => 200, 'editor' => 200, 'docspress_manager' => 200, 'author' => 403, 'contributor' => 403, 'subscriber' => 403 ) as $role => $expected ) {
            list( $status ) = self::feedback_rest( 'GET', '', array(), self::user( $role ) );
            $this->assertSame( $expected, $status, "$role list status" );
        }
        list( $status ) = self::feedback_rest( 'GET', '' );
        $this->assertSame( 401, $status, 'a visitor cannot list feedback' );
    }

    public function test_the_inbox_filters_by_status_article_and_answer_and_records_each_change_once() {
        self::feedback_client( '203.0.113.15' );
        $editor = self::user( 'editor' );
        $a1     = self::feedback_article( 'Inbox One' );
        $a2     = self::feedback_article( 'Inbox Two' );
        $f1     = DocsPress_Feedback::submit( array( 'article' => $a1, 'vote' => 'negative', 'comment' => 'Inbox first.' ) );
        $f2     = DocsPress_Feedback::submit( array( 'article' => $a2, 'vote' => 'positive', 'comment' => 'Inbox second.' ) );

        list( , $list ) = self::feedback_rest( 'GET', '', array( 'article' => $a1 ), $editor );
        $this->assertSame( array( 'Inbox first.' ), wp_list_pluck( $list['items'], 'comment' ), 'article filter' );
        $this->assertSame( get_permalink( $a1 ), $list['items'][0]['article']['link'], 'entry links to its article' );
        $this->assertTrue( in_array( 'Inbox One', wp_list_pluck( $list['articles'], 'title' ), true ), 'article choices' );

        list( , $list ) = self::feedback_rest( 'GET', '', array( 'vote' => 'positive', 'search' => 'Inbox' ), $editor );
        $this->assertSame( array( 'Inbox second.' ), wp_list_pluck( $list['items'], 'comment' ), 'answer filter' );

        list( $status, $entry ) = self::feedback_rest( 'POST', "/{$f1['id']}", array( 'status' => 'in-progress', 'assignee' => $editor ), $editor );
        $this->assertSame( 200, $status, 'update status' );
        $this->assertSame( 'in-progress', $entry['status'], 'status changed' );
        $this->assertSame( $editor, $entry['assignee']['id'], 'assignee changed' );
        $this->assertSame( array( 'status', 'assignee' ), wp_list_pluck( $entry['history'], 'type' ), 'two history rows' );

        list( , $entry ) = self::feedback_rest( 'POST', "/{$f1['id']}", array( 'status' => 'in-progress', 'assignee' => $editor ), $editor );
        $this->assertSame( 2, count( $entry['history'] ), 'setting the same values adds no history' );

        list( , $list ) = self::feedback_rest( 'GET', '', array( 'status' => 'in-progress' ), $editor );
        $this->assertSame( array( $f1['id'] ), wp_list_pluck( $list['items'], 'id' ), 'status filter' );
        $this->assertTrue( $list['counts']['in-progress'] >= 1 && $list['counts']['all'] >= 2, 'counts per status' );

        list( $status ) = self::feedback_rest( 'POST', "/{$f1['id']}", array( 'assignee' => self::user( 'author' ) ), $editor );
        $this->assertSame( 400, $status, 'an author cannot be assigned' );

        list( , $entry ) = self::feedback_rest( 'POST', "/{$f1['id']}", array( 'assignee' => 0 ), $editor );
        $this->assertSame( null, $entry['assignee'], 'assignee removed' );

        list( , $entry ) = self::feedback_rest( 'POST', "/{$f1['id']}/notes", array( 'text' => 'Asked the reader for a screenshot.', 'request_id' => 'note-request-0001' ), $editor );
        self::feedback_rest( 'POST', "/{$f1['id']}/notes", array( 'text' => 'Asked the reader for a screenshot.', 'request_id' => 'note-request-0001' ), $editor );
        list( , $entry ) = self::feedback_rest( 'GET', "/{$f1['id']}", array(), $editor );
        list( , $entry ) = self::feedback_rest( 'GET', "/{$f1['id']}", array(), $editor );
        $notes = wp_list_filter( $entry['history'], array( 'type' => 'note' ) );
        $unassigned = wp_list_filter( $entry['history'], array( 'type' => 'assignee' ) );
        $this->assertSame( '', end( $unassigned )['value'], 'removing the assignee reads as a removal' );
        $this->assertSame( 1, count( $notes ), 'a repeated note request adds one note' );
        $this->assertSame( 'Asked the reader for a screenshot.', array_values( $notes )[0]['value'], 'note text' );

        list( $status ) = self::feedback_rest( 'POST', "/{$f2['id']}", array( 'status' => 'resolved' ), self::user( 'author' ) );
        $this->assertSame( 403, $status, 'an author cannot change feedback' );
    }

    public function test_comments_and_notes_keep_what_was_typed_code_and_encoded_addresses_included() {
        self::feedback_client( '203.0.113.16' );
        $article = self::feedback_article( 'Literal Article' );
        $text    = "If a < b the sample breaks.\nThe <Button> prop is wrong; see /a%20b and 100%ab.";
        $result  = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => $text ) );

        $this->assertSame( $text, get_post_field( 'post_content', $result['id'] ), 'stored as typed' );

        list( , $entry ) = self::feedback_rest( 'POST', "/{$result['id']}/notes", array( 'text' => 'check if x < y and <b>' ), self::user( 'editor' ) );
        $this->assertSame( 'check if x < y and <b>', $entry['history'][0]['value'], 'note as typed' );
        $this->assertSame( $text, $entry['comment'], 'inbox returns the text as typed' );

        $exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
        DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => "Use <Button>\x07 here.", 'email' => 'literal@example.test' ) );
        $export = call_user_func( $exporters['docspress-feedback']['callback'], 'literal@example.test', 1 );
        $values = wp_list_pluck( $export['data'][0]['data'], 'value', 'name' );
        $this->assertSame( 'Use &lt;Button&gt; here.', $values['Comment'], 'the export report shows the text, without control characters' );
    }

    public function test_the_inbox_hides_an_article_the_user_cannot_read_and_keeps_a_deleted_assignee_in_the_history() {
        self::feedback_client( '203.0.113.17' );
        $editor  = self::user( 'editor' );
        $article = self::feedback_article( 'Hidden Article' );
        $result  = DocsPress_Feedback::submit( array( 'article' => $article, 'comment' => 'About a private page.' ) );
        wp_update_post( array( 'ID' => $article, 'post_status' => 'private', 'post_author' => 1 ) );

        add_role( 'feedback_triage', 'Feedback triage', array( 'read' => true, 'edit_docs' => true, 'edit_others_docs' => true ) );
        $triage = wp_insert_user( array( 'user_login' => 'test-triage', 'user_pass' => wp_generate_password(), 'role' => 'feedback_triage' ) );

        list( , $entry ) = self::feedback_rest( 'GET', "/{$result['id']}", array(), $triage );
        $this->assertSame( null, $entry['article'], 'no private article title for a user who cannot read it' );
        list( , $entry ) = self::feedback_rest( 'GET', "/{$result['id']}", array(), $editor );
        $this->assertTrue( false !== strpos( $entry['article']['title'], 'Hidden Article' ), 'an editor still sees it' );

        $gone = wp_insert_user( array( 'user_login' => 'test-gone', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'display_name' => 'Gone Editor' ) );
        self::feedback_rest( 'POST', "/{$result['id']}", array( 'assignee' => $gone ), $editor );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $gone );
        list( , $entry ) = self::feedback_rest( 'GET', "/{$result['id']}", array(), $editor );
        $last = wp_list_filter( $entry['history'], array( 'type' => 'assignee' ) );
        $this->assertSame( 'a deleted user', array_values( $last )[0]['value'], 'history keeps that it was assigned' );
        remove_role( 'feedback_triage' );
    }

    public function test_the_eraser_reports_entries_it_could_not_delete_and_does_not_loop_on_a_full_page_of_them() {
        $article = self::feedback_article( 'Kept Article' );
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

        $this->assertSame( false, $erased['items_removed'], 'nothing removed' );
        $this->assertSame( true, $erased['items_retained'], 'retained reported' );
        $this->assertSame( true, $erased['done'], 'a full page that deletes nothing is done, so the tool stops asking' );
    }
}
