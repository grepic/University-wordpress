<?php
/**
 * CRM payload helpers.
 *
 * @package Grepic\Uni
 */

use Grepic\Uni\Crm\Crm;
use PHPUnit\Framework\TestCase;

class CrmTest extends TestCase {

	public function test_mapping_skips_bad_lines(): void {
		$this->assertSame(
			array(
				'first_name' => 'FirstName',
				'email'      => 'Email__c',
			),
			Crm::mapping( "first_name = FirstName\nbad line\nemail=Email__c\nBad Key = x\nprogram = <script>" )
		);
	}

	public function test_payload_and_tracking(): void {
		$tracking = Crm::tracking(
			array(
				'utm_source'   => 'google',
				'utm_campaign' => '<b>x</b>',
				'other'        => 'y',
			)
		);
		$this->assertSame( array( 'utm_source' => 'google' ), $tracking );
		$out = Crm::payload(
			array(
				'first_name' => 'Ana',
				'topics'     => array( 'Law', 'Policy' ),
			),
			array( 'first_name' => 'FirstName' ),
			$tracking,
			array(
				'program' => 'juris-doctor',
				'page'    => '',
			)
		);
		$this->assertSame(
			array(
				'FirstName'  => 'Ana',
				'topics'     => 'Law;Policy',
				'utm_source' => 'google',
				'program'    => 'juris-doctor',
			),
			$out
		);
	}
}
