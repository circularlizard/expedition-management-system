<?php
declare(strict_types=1);

namespace EMS\Tests\Unit\Modules\Notifications;

use Brain\Monkey\Functions;
use EMS\Modules\Notifications\Services\TemplateRecipientResolver;
use EMS\Tests\EMSTestCase;

class TemplateRecipientResolverTest extends EMSTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_option' )->alias( static fn( string $k, $default = false ) => $default );
	}

	public function test_deduplicates_emails_case_insensitively_and_strips_to_from_cc_and_bcc(): void {
		$resolver = new TemplateRecipientResolver();
		$policy   = TemplateRecipientResolver::defaultPolicy(
			array(
				'primary_to'       => 'explorer',
				'cc_rules'         => array(
					'linked_parents' => true,
					'second_parent'  => true,
					'custom_emails'  => array( 'EXPLORER@Example.com', 'extra@example.com' ),
				),
				'bcc_rules'        => array(
					'shared_mailbox' => true,
					'custom_emails'  => array( 'Parent1@example.com', 'archive@example.com' ),
				),
				'leader_copy_mode' => 'per_email_bcc',
			)
		);

		$env = $resolver->resolveEnvelope(
			array(
				'resolved_explorer_email' => 'Explorer@example.com',
				'resolved_parent_email'   => 'parent1@example.com',
				'osm_p1_email1'           => 'PARENT1@EXAMPLE.COM',
				'osm_p2_email1'           => 'parent2@example.com',
				'signup_parent_email'     => 'parent1@example.com',
			),
			$policy
		);

		$this->assertSame( 'ready', $env['status'] );
		$this->assertIsString( $env['to'] );
		$this->assertSame( 'explorer@example.com', $env['to'] );
		$this->assertSame(
			array( 'parent1@example.com', 'parent2@example.com', 'extra@example.com' ),
			$env['cc']
		);
		// parent1@example.com is in CC, so stripped from BCC; archive@example.com and shared_mailbox remain.
		$this->assertSame(
			array( TemplateRecipientResolver::DEFAULT_SHARED_MAILBOX, 'archive@example.com' ),
			$env['bcc']
		);
	}

	public function test_informational_broadcast_promotes_parent_when_explorer_email_blank(): void {
		$resolver = new TemplateRecipientResolver();
		$policy   = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'explorer' ) );

		$env = $resolver->resolveEnvelope(
			array(
				'explorer_email' => '',
				'parent_email'   => 'ParentOnly@example.com',
			),
			$policy
		);

		$this->assertSame( 'ready', $env['status'] );
		$this->assertSame( 'parentonly@example.com', $env['to'] );
		$this->assertSame( array(), $env['cc'] );
	}

	public function test_single_digest_collects_digest_targets_instead_of_per_email_bcc(): void {
		$resolver = new TemplateRecipientResolver();
		$policy   = TemplateRecipientResolver::defaultPolicy(
			array(
				'primary_to'       => 'explorer',
				'bcc_rules'        => array(
					'unit_leader'    => true,
					'assigned_lic'   => true,
					'shared_mailbox' => true,
				),
				'leader_copy_mode' => 'single_digest',
			)
		);

		$env = $resolver->resolveEnvelope(
			array(
				'explorer_email'     => 'exp@example.com',
				'parent_email'       => 'par@example.com',
				'unit_leader_email'  => 'leader@example.com',
				'assigned_lic_email' => 'lic@example.com',
			),
			$policy
		);

		$this->assertSame( array(), $env['bcc'] );
		$this->assertSame(
			array( 'leader@example.com', 'lic@example.com', TemplateRecipientResolver::DEFAULT_SHARED_MAILBOX ),
			$env['digest_bcc_targets']
		);
	}

	public function test_place_offer_under_18_with_distinct_emails_sends_split_pair(): void {
		$resolver   = new TemplateRecipientResolver();
		$parentPol  = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'parent' ) );
		$explorerPol = TemplateRecipientResolver::defaultPolicy(
			array(
				'primary_to' => 'explorer',
				'cc_rules'   => array( 'linked_parents' => false ),
			)
		);

		$res = $resolver->resolvePlaceOfferEnvelopes(
			array(
				'dob'                     => '2010-05-01',
				'unit_name'               => 'Kelso ESU',
				'resolved_explorer_email' => 'youth@example.com',
				'osm_p1_email1'           => 'mum@example.com',
				'osm_p2_email1'           => 'dad@example.com',
			),
			$parentPol,
			$explorerPol,
			'2026-06-01'
		);

		$this->assertFalse( $res['is_adult'] );
		$this->assertFalse( $res['blocked'] );
		$this->assertCount( 2, $res['envelopes'] );

		$this->assertSame( 'expedition_place_offer_parent', $res['envelopes'][0]['template_slug'] );
		$this->assertSame( 'parent', $res['envelopes'][0]['actor_role'] );
		$this->assertTrue( $res['envelopes'][0]['include_action_links'] );
		$this->assertSame( 'mum@example.com', $res['envelopes'][0]['to'] );
		$this->assertSame( array( 'dad@example.com' ), $res['envelopes'][0]['cc'] );

		$this->assertSame( 'expedition_place_offer_explorer', $res['envelopes'][1]['template_slug'] );
		$this->assertSame( 'explorer', $res['envelopes'][1]['actor_role'] );
		$this->assertFalse( $res['envelopes'][1]['include_action_links'] );
		$this->assertSame( 'youth@example.com', $res['envelopes'][1]['to'] );
		$this->assertSame( array(), $res['envelopes'][1]['cc'] );
	}

	public function test_place_offer_suppresses_explorer_email_when_shared_with_parent(): void {
		$resolver    = new TemplateRecipientResolver();
		$parentPol   = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'parent' ) );
		$explorerPol = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'explorer' ) );

		$res = $resolver->resolvePlaceOfferEnvelopes(
			array(
				'dob'                     => '2010-05-01',
				'resolved_explorer_email' => 'Family@Example.com',
				'resolved_parent_email'   => 'family@example.com',
			),
			$parentPol,
			$explorerPol,
			'2026-06-01'
		);

		$this->assertFalse( $res['blocked'] );
		$this->assertCount( 1, $res['envelopes'] );
		$this->assertSame( 'expedition_place_offer_parent', $res['envelopes'][0]['template_slug'] );
		$this->assertTrue( $res['envelopes'][0]['include_action_links'] );
	}

	public function test_place_offer_blocks_under_18_with_missing_parent_email(): void {
		$resolver    = new TemplateRecipientResolver();
		$parentPol   = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'parent' ) );
		$explorerPol = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'explorer' ) );

		$res = $resolver->resolvePlaceOfferEnvelopes(
			array(
				'dob'                     => '2010-05-01',
				'resolved_explorer_email' => 'minor@example.com',
				'resolved_parent_email'   => '',
			),
			$parentPol,
			$explorerPol,
			'2026-06-01'
		);

		$this->assertTrue( $res['blocked'] );
		$this->assertSame( 'missing_parent_email', $res['blocker_reason'] );
		$this->assertSame( array(), $res['envelopes'] );
	}

	public function test_place_offer_treats_adult_networker_as_self_approving(): void {
		$resolver    = new TemplateRecipientResolver();
		$parentPol   = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'parent' ) );
		$explorerPol = TemplateRecipientResolver::defaultPolicy( array( 'primary_to' => 'explorer' ) );

		$res = $resolver->resolvePlaceOfferEnvelopes(
			array(
				'dob'                     => '2007-01-15',
				'unit_name'               => 'Edinburgh Network',
				'resolved_explorer_email' => 'networker@example.com',
				'resolved_parent_email'   => 'oldparent@example.com',
			),
			$parentPol,
			$explorerPol,
			'2026-06-01'
		);

		$this->assertTrue( $res['is_adult'] );
		$this->assertFalse( $res['blocked'] );
		$this->assertCount( 1, $res['envelopes'] );
		$this->assertSame( 'expedition_place_offer_parent', $res['envelopes'][0]['template_slug'] );
		$this->assertSame( 'networker', $res['envelopes'][0]['actor_role'] );
		$this->assertSame( 'networker@example.com', $res['envelopes'][0]['to'] );
		$this->assertSame( array(), $res['envelopes'][0]['cc'] );
	}
}
