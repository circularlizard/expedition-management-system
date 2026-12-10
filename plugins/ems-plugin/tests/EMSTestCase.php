<?php
namespace EMS\Tests;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;

class EMSTestCase extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubs( [ 'delete_transient', 'get_transient', 'set_transient', 'esc_html', 'esc_attr', 'esc_html__', 'esc_html_e', '__', 'esc_attr_e', 'esc_attr__', 'admin_url', 'sanitize_text_field', 'sanitize_email', 'sanitize_textarea_field', 'sanitize_key', 'esc_url', 'esc_url_raw', 'update_option', 'delete_option', 'current_time', 'get_current_user_id', 'get_users', 'wp_unslash', 'wp_enqueue_script', 'plugin_dir_url', 'wp_specialchars_decode' ] );
        Functions\when( 'wp_specialchars_decode' )->alias( fn( $text ) => (string) $text );
        Functions\when( 'plugin_dir_url' )->justReturn( 'http://example.com/wp-content/plugins/ems-plugin/' );
        Functions\when( 'wp_unslash' )->alias( fn( $text ) => $text );
        Functions\when( 'esc_html' )->alias( fn( $text ) => $text );
        Functions\when( 'esc_attr' )->alias( fn( $text ) => $text );
        Functions\when( 'esc_html__' )->alias( fn( $text ) => $text );
        Functions\when( 'esc_html_e' )->alias( fn( $text ) => print $text );
        Functions\when( 'esc_attr_e' )->alias( fn( $text ) => print $text );
        Functions\when( '__' )->alias( fn( $text ) => $text );
        Functions\when( 'sanitize_text_field' )->alias( fn( $text ) => $text );
        Functions\when( 'sanitize_email' )->alias( fn( $text ) => $text );
        Functions\when( 'sanitize_textarea_field' )->alias( fn( $text ) => $text );
        Functions\when( 'sanitize_key' )->alias( fn( $text ) => strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $text ) ) );
        Functions\when( 'esc_url' )->alias( fn( $text ) => $text );
        Functions\when( 'esc_url_raw' )->alias( fn( $text ) => $text );
        Functions\when( 'current_time' )->justReturn( '2026-06-13 20:00:00' );
        Functions\when( 'home_url' )->alias( fn( $path = '' ) => 'http://example.com' . $path );
        Functions\when( 'add_query_arg' )->alias( function( $key, $val = '', $url = '' ) {
            if ( is_array( $key ) ) {
                $base = (string) $val;
                $sep  = str_contains( $base, '?' ) ? '&' : '?';
                return $base . $sep . http_build_query( $key );
            }
            $base = (string) $url;
            $sep  = str_contains( $base, '?' ) ? '&' : '?';
            return $base . $sep . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $val );
        } );
        Functions\when( 'wp_salt' )->justReturn( 'ems-test-salt-key' );
        Functions\when( 'get_bloginfo' )->justReturn( 'EMS Test' );
        Functions\when( 'get_current_user_id' )->justReturn( 1 );
        Functions\when( 'add_shortcode' )->justReturn( true );
        Functions\when( 'shortcode_atts' )->alias( function( $pairs, $atts ) {
            return array_merge( $pairs, (array) $atts );
        } );
        Functions\when( 'wp_get_current_user' )->alias( function() {
            $user = \Mockery::mock( \WP_User::class );
            $user->roles = [ 'ems_parent' ];
            $user->ID = 1;
            $user->user_email = 'parent@example.com';
            $user->user_firstname = 'Parent';
            $user->user_lastname = 'User';
            $user->display_name = 'Parent User';
            $user->exists = true;
            return $user;
        } );
        Functions\when( 'wp_get_session_token' )->justReturn( 'mock-session-token' );
        Functions\when( 'wp_die' )->alias( function( $message ) {
            throw new \Exception( $message );
        } );
        Functions\when( 'wp_safe_remote_get' )->alias( function( $url, $args = null ) {
            if ( func_num_args() > 1 ) {
                return wp_remote_get( $url, $args );
            }
            return wp_remote_get( $url );
        } );
        Functions\when( 'wp_safe_remote_post' )->alias( function( $url, $args = null ) {
            if ( func_num_args() > 1 ) {
                return wp_remote_post( $url, $args );
            }
            return wp_remote_post( $url );
        } );

        global $wpdb;
        $wpdb = null;
    }

    protected function tearDown(): void {
        global $wpdb;
        $wpdb = null;

        // Reset all properties on the test class instance to prevent Mockery mock memory leakage / destructor crashes.
        // We do this BEFORE closing Mockery/Monkey so that destructors run while the container is still open.
        $refl = new \ReflectionClass( $this );
        foreach ( $refl->getProperties() as $prop ) {
            if ( ! $prop->isStatic() && ! str_starts_with( $prop->getDeclaringClass()->getName(), 'PHPUnit\\' ) ) {
                $name = $prop->getName();
                $declaringClass = $prop->getDeclaringClass()->getName();
                $unsetter = \Closure::bind( function( $name ) {
                    unset( $this->$name );
                }, $this, $declaringClass );
                $unsetter( $name );
            }
        }

        Monkey\tearDown();
        if ( class_exists( '\Mockery' ) ) {
            \Mockery::close();
        }

        parent::tearDown();
    }
}
