<?php
/**
 * Read-only reports for a signed-in administrator's tools, such as the monthly
 * website check-up: the freshness check, the "not found" list, and what each
 * page tells search engines.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_abilities_api_categories_init',
	function () {
		wp_register_ability_category( 'lai-seo', array( 'label' => 'LAI SEO', 'description' => 'Search and AI-assistant reports for the LAI website.' ) );
	}
);

add_action(
	'wp_abilities_api_init',
	function () {
		$reports = array(
			'freshness-check' => array(
				'Freshness check',
				'What needs a person\'s attention so search engines and AI assistants give out correct details: missing descriptions, unconfirmed office facts, dates that have passed, and pages not updated in a year.',
				function () {
					return array( 'standby' => lai_seo_standby(), 'items' => lai_seo_check() );
				},
			),
			'not-found'       => array(
				'Pages not found',
				'Addresses visitors asked for that do not exist, with how many times and the last date. Holds nothing about the visitors.',
				function () {
					return array( 'items' => lai_seo_404s() );
				},
			),
			'pages'           => array(
				'Page titles and descriptions',
				'The address, title and description LAI SEO gives each page, post, meeting and location, and whether it is kept out of search. Works while Rank Math is still on, to compare the two.',
				function () {
					return array( 'standby' => lai_seo_standby(), 'items' => array_map( 'lai_seo_page', lai_seo_post_ids() ) );
				},
			),
			'llms-txt'        => array(
				'AI summary file',
				'The llms.txt text LAI SEO writes from the live site.',
				function () {
					return array( 'text' => lai_seo_llms() );
				},
			),
		);
		foreach ( $reports as $name => $r ) {
			wp_register_ability(
				'lai-seo/' . $name,
				array(
					'label'               => $r[0],
					'description'         => $r[1],
					'category'            => 'lai-seo',
					'input_schema'        => array( 'type' => 'object', 'properties' => array(), 'additionalProperties' => false, 'default' => array() ),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => $r[2],
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
					'meta'                => array(
						'show_in_rest' => true,
						'mcp'          => array( 'public' => true ),
						'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					),
				)
			);
		}
	}
);
