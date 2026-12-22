<?php
/**
 * Structured data: one JSON-LD graph per page. The business and the website are named once and referred to by @id.
 * On shop pages WooCommerce adds its Product; its own website and breadcrumb data are left out, so nothing is doubled.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Schema {

	/** The kinds of local business offered in the settings. */
	public static function local_types() {
		return array(
			'LocalBusiness'           => __( 'Local business', 'snn' ),
			'Bakery'                  => __( 'Bakery', 'snn' ),
			'Restaurant'              => __( 'Restaurant', 'snn' ),
			'CafeOrCoffeeShop'        => __( 'Café', 'snn' ),
			'BarOrPub'                => __( 'Bar or pub', 'snn' ),
			'Hotel'                   => __( 'Hotel', 'snn' ),
			'Store'                   => __( 'Shop', 'snn' ),
			'HairSalon'               => __( 'Hair salon', 'snn' ),
			'BeautySalon'             => __( 'Beauty salon', 'snn' ),
			'HealthClub'              => __( 'Gym', 'snn' ),
			'MedicalClinic'           => __( 'Medical practice', 'snn' ),
			'Dentist'                 => __( 'Dentist', 'snn' ),
			'Pharmacy'                => __( 'Pharmacy', 'snn' ),
			'LegalService'            => __( 'Law firm', 'snn' ),
			'AccountingService'       => __( 'Tax or accounting', 'snn' ),
			'RealEstateAgent'         => __( 'Real estate agent', 'snn' ),
			'InsuranceAgency'         => __( 'Insurance agency', 'snn' ),
			'TravelAgency'            => __( 'Travel agency', 'snn' ),
			'AutoRepair'              => __( 'Car repair', 'snn' ),
			'AutoDealer'              => __( 'Car dealer', 'snn' ),
			'Electrician'             => __( 'Electrician', 'snn' ),
			'Plumber'                 => __( 'Plumber', 'snn' ),
			'RoofingContractor'       => __( 'Roofer', 'snn' ),
			'HousePainter'            => __( 'Painter', 'snn' ),
			'GeneralContractor'       => __( 'Building contractor', 'snn' ),
			'MovingCompany'           => __( 'Moving company', 'snn' ),
			'ChildCare'               => __( 'Child care', 'snn' ),
			'ProfessionalService'     => __( 'Professional service', 'snn' ),
		);
	}

	/**
	 * "Mo-Fr 06:00-18:00, Sa 06:00-13:00" as opening hours; English and German day names. Returns array( list, the parts
	 * that could not be read ).
	 */
	public static function hours( $text ) {
		$days  = array( 'mo' => 'Monday', 'tu' => 'Tuesday', 'di' => 'Tuesday', 'we' => 'Wednesday', 'mi' => 'Wednesday', 'th' => 'Thursday', 'do' => 'Thursday', 'fr' => 'Friday', 'sa' => 'Saturday', 'su' => 'Sunday', 'so' => 'Sunday' );
		$order = array_values( array_unique( $days ) );
		$out   = array();
		$wrong = array();
		$last  = array();
		foreach ( preg_split( '/[,;]+/', (string) $text ) as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			if ( ! preg_match( '/^(?:([a-z]{2})[a-z.]*\s*(?:[-–—]\s*([a-z]{2})[a-z.]*)?\s+)?(\d{1,2})(?:[:.](\d{2}))?\s*[-–—]\s*(\d{1,2})(?:[:.](\d{2}))?$/iu', $part, $m ) ) {
				$wrong[] = $part;
				continue;
			}
			$from = strtolower( $m[1] );
			$to   = strtolower( $m[2] );
			if ( '' === $from ) {
				$list = $last; // "Mo-Fr 08:00-12:00, 13:00-17:00".
			} elseif ( ! isset( $days[ $from ] ) || ( '' !== $to && ! isset( $days[ $to ] ) ) ) {
				$list = array();
			} else {
				$a    = array_search( $days[ $from ], $order, true );
				$b    = '' !== $to ? array_search( $days[ $to ], $order, true ) : $a;
				$list = array();
				for ( $i = $a; ; $i = ( $i + 1 ) % 7 ) {
					$list[] = $order[ $i ];
					if ( $i === $b ) {
						break;
					}
				}
			}
			if ( ! $list || $m[3] > 24 || $m[5] > 24 || (int) ( $m[4] ?? 0 ) > 59 || (int) ( $m[6] ?? 0 ) > 59 ) {
				$wrong[] = $part;
				continue;
			}
			$last  = $list;
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => $list,
				'opens'     => sprintf( '%02d:%02d', $m[3], $m[4] ?? 0 ),
				'closes'    => 24 === (int) $m[5] ? '23:59' : sprintf( '%02d:%02d', $m[5], $m[6] ?? 0 ),
			);
		}
		return array( $out, $wrong );
	}

	private static function image_node( $id ) {
		$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : null;
		return $src ? array_filter( array( '@type' => 'ImageObject', 'url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2] ) ) : null;
	}

	/** Who the website belongs to. */
	public static function publisher( ?array $b = null ) {
		$b     = $b ?? SNN_SEO_Settings::get( 'business' );
		$types = array( 'organization' => 'Organization', 'person' => 'Person', 'local' => $b['type'] );
		$node  = array(
			'@type' => $types[ $b['kind'] ],
			'@id'   => home_url( '/#publisher' ),
			'name'  => '' !== $b['name'] ? $b['name'] : get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);
		$logo = self::image_node( $b['logo'] ? $b['logo'] : (int) get_theme_mod( 'custom_logo' ) );
		if ( $logo ) {
			$node[ 'person' === $b['kind'] ? 'image' : 'logo' ] = $logo;
			if ( 'local' === $b['kind'] ) {
				$node['image'] = $logo['url'];
			}
		}
		$node['email']     = $b['email'];
		$node['telephone'] = $b['phone'];
		$node['sameAs']    = $b['profiles'];
		if ( 'person' !== $b['kind'] ) {
			$address = array_filter( array( 'streetAddress' => $b['street'], 'postalCode' => $b['postcode'], 'addressLocality' => $b['city'], 'addressRegion' => $b['region'], 'addressCountry' => $b['country'] ) );
			$node['address'] = $address ? array( '@type' => 'PostalAddress' ) + $address : null;
		}
		if ( 'local' === $b['kind'] ) {
			$node['openingHoursSpecification'] = self::hours( $b['hours'] )[0];
			$node['priceRange']                = $b['price'];
		}
		return array_filter( $node );
	}

	public static function graph( array $p ) {
		if ( in_array( $p['kind'], array( '', '404', 'search' ), true ) ) {
			return array();
		}
		$url   = SNN_SEO_Page::address( $p );
		$lang  = get_bloginfo( 'language' );
		$graph = array(
			self::publisher(),
			array(
				'@type'      => 'WebSite',
				'@id'        => home_url( '/#website' ),
				'url'        => home_url( '/' ),
				'name'       => get_bloginfo( 'name' ),
				'inLanguage' => $lang,
				'publisher'  => array( '@id' => home_url( '/#publisher' ) ),
			),
		);

		$article = 'post' === $p['kind'] && in_array( $p['type'], array( 'Article', 'BlogPosting', 'NewsArticle' ), true );
		$page    = array(
			'@type'       => $article ? 'WebPage' : $p['type'],
			'@id'         => $url,
			'url'         => $url,
			'name'        => $p['title'],
			'description' => $p['description'],
			'inLanguage'  => $lang,
			'isPartOf'    => array( '@id' => home_url( '/#website' ) ),
		);
		$image = SNN_SEO_Page::image( $p );
		if ( $image ) {
			$page['primaryImageOfPage'] = array( '@type' => 'ImageObject', 'url' => $image['url'], 'width' => $image['width'], 'height' => $image['height'] );
		}
		if ( is_front_page() ) {
			$page['about'] = array( '@id' => home_url( '/#publisher' ) );
		}
		$post = 'post' === $p['kind'] ? $p['object'] : null;
		if ( $post ) {
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
		}

		$trail = SNN_SEO_Breadcrumbs::trail();
		if ( count( $trail ) > 1 ) {
			$items = array();
			foreach ( $trail as $i => $step ) {
				$items[] = array_filter( array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => SNN_SEO_Text::plain( $step[0] ), 'item' => '' !== $step[1] ? SNN_SEO::localize( $step[1] ) : '' ) );
			}
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
			$graph[]            = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
		}

		if ( 'author' === $p['kind'] ) {
			$page['mainEntity'] = array( '@id' => $url . '#person' );
			$graph[]            = self::person( $p['object'], $url . '#person' );
		}
		$graph[] = array_filter( $page );

		if ( $article ) {
			$author  = get_userdata( $post->post_author );
			$graph[] = array_filter(
				array(
					'@type'            => $p['type'],
					'@id'              => $url . '#article',
					'headline'         => SNN_SEO_Text::cut( SNN_SEO_Text::plain( get_the_title( $post ) ), 110 ),
					'mainEntityOfPage' => array( '@id' => $url ),
					'datePublished'    => $page['datePublished'],
					'dateModified'     => $page['dateModified'],
					'image'            => $image ? array( $image['url'] ) : null,
					'author'           => $author ? self::person( $author, get_author_posts_url( $author->ID ) . '#person' ) : null,
					'publisher'        => array( '@id' => home_url( '/#publisher' ) ),
					'inLanguage'       => $lang,
				)
			);
		}
		return (array) apply_filters( 'snn_seo_schema', $graph, $p );
	}

	private static function person( WP_User $user, $id ) {
		return array_filter(
			array(
				'@type'       => 'Person',
				'@id'         => $id,
				'name'        => $user->display_name,
				'url'         => get_author_posts_url( $user->ID ),
				'description' => SNN_SEO_Text::plain( $user->description ),
				'sameAs'      => $user->user_url ? array( $user->user_url ) : null,
			)
		);
	}
}
