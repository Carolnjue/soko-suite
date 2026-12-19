<?php
/**
 * Website content model: pages built from sections, plus header, footer and brand.
 * Site Studio in the Desk edits this; the storefront renders it.
 *
 * @package Soko_Suite
 */

defined( 'ABSPATH' ) || exit;

final class Soko_Sections {

	/* ============================================================ schema */

	public static function schema() {
		$cta  = array(
			array( 'k' => 'cta_label', 'label' => 'Button text', 'type' => 'text' ),
			array( 'k' => 'cta_link', 'label' => 'Button link', 'type' => 'link' ),
		);
		$head = array(
			array( 'k' => 'title', 'label' => 'Heading', 'type' => 'text' ),
			array( 'k' => 'text', 'label' => 'Intro text', 'type' => 'textarea' ),
		);
		$icons = soko_icon_names();
		return array(
			'hero_carousel' => array(
				'label'  => 'Hero carousel',
				'desc'   => 'Full-width sliding banners at the top of a page.',
				'fields' => array(
					array( 'k' => 'slides', 'label' => 'Slides', 'type' => 'items', 'fields' => array(
						array( 'k' => 'tab', 'label' => 'Tab label', 'type' => 'text' ),
						array( 'k' => 'kicker', 'label' => 'Small line above headline', 'type' => 'text' ),
						array( 'k' => 'title', 'label' => 'Headline', 'type' => 'text' ),
						array( 'k' => 'text', 'label' => 'Text', 'type' => 'textarea' ),
						array( 'k' => 'cta_label', 'label' => 'Main button', 'type' => 'text' ),
						array( 'k' => 'cta_link', 'label' => 'Main button link', 'type' => 'link' ),
						array( 'k' => 'cta2_label', 'label' => 'Second button', 'type' => 'text' ),
						array( 'k' => 'cta2_link', 'label' => 'Second button link', 'type' => 'link' ),
						array( 'k' => 'scene', 'label' => 'Illustration', 'type' => 'select', 'options' => array( 'home' => 'Home with rooftop solar', 'business' => 'Business and carport', 'farm' => 'Farm and borehole', 'water' => 'Solar water heating', 'light' => 'Street lights at dusk' ) ),
						array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ),
						array( 'k' => 'fact', 'label' => 'Badge figure (e.g. 70 kW)', 'type' => 'text' ),
						array( 'k' => 'fact_text', 'label' => 'Badge text', 'type' => 'text' ),
					) ),
					array( 'k' => 'autoplay', 'label' => 'Slide automatically', 'type' => 'toggle' ),
				),
			),
			'page_hero'     => array(
				'label'  => 'Page banner',
				'desc'   => 'A heading band for inner pages.',
				'fields' => array_merge( $head, $cta, array(
					array( 'k' => 'track', 'label' => 'Stages drawn on the large figure (optional)', 'type' => 'items', 'fields' => array( array( 'k' => 'icon', 'label' => 'Icon', 'type' => 'select', 'options' => array_combine( $icons, $icons ) ), array( 'k' => 'title', 'label' => 'Title', 'type' => 'text' ), array( 'k' => 'text', 'label' => 'Text', 'type' => 'text' ) ) ),
					array( 'k' => 'style', 'label' => 'Style', 'type' => 'select', 'options' => array( 'sky' => 'Light sky', 'blue' => 'Soft gradient', 'photo' => 'Photo', 'split' => 'Text beside photo', 'mosaic' => 'Project photo mosaic with figures', 'actions' => 'Quick contact buttons', 'network' => 'Connected network illustration', 'figure' => 'Large figure beside the text' ) ),
					array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ),
					array( 'k' => 'scene', 'label' => 'Illustration (when no photo)', 'type' => 'select', 'options' => array( '' => 'None', 'home' => 'Home', 'business' => 'Business', 'farm' => 'Farm', 'water' => 'Water heating', 'light' => 'Street lights' ) ),
					array( 'k' => 'fact', 'label' => 'Large figure (figure style, e.g. 3 months)', 'type' => 'text' ),
					array( 'k' => 'fact_text', 'label' => 'Line under the figure', 'type' => 'text' ),
				) ),
			),
			'trust_strip'   => array(
				'label'  => 'Trust strip',
				'desc'   => 'A coloured band of short promises.',
				'fields' => array(
					array( 'k' => 'items', 'label' => 'Points', 'type' => 'items', 'fields' => array(
						array( 'k' => 'icon', 'label' => 'Icon', 'type' => 'select', 'options' => array_combine( $icons, $icons ) ),
						array( 'k' => 'title', 'label' => 'Bold line', 'type' => 'text' ),
						array( 'k' => 'text', 'label' => 'Second line', 'type' => 'text' ),
					) ),
				),
			),
			'categories'    => array( 'label' => 'Shop by category', 'desc' => 'Tiles for every product category.', 'fields' => $head ),
			'planner'       => array( 'label' => 'Solar calculator', 'desc' => 'Visitors tap appliances and get a sized system with a price.', 'fields' => $head ),
			'products'      => array(
				'label'  => 'Product grid',
				'desc'   => 'Featured, on offer or a category.',
				'fields' => array_merge( $head, array(
					array( 'k' => 'source', 'label' => 'Show', 'type' => 'select', 'options' => array( 'featured' => 'Featured products', 'offer' => 'Products on offer', 'category' => 'One category', 'new' => 'Newest products' ) ),
					array( 'k' => 'category', 'label' => 'Category', 'type' => 'category' ),
					array( 'k' => 'tabs', 'label' => 'Show category tabs', 'type' => 'toggle' ),
					array( 'k' => 'limit', 'label' => 'How many', 'type' => 'number' ),
				) ),
			),
			'services'      => array(
				'label'  => 'Services',
				'desc'   => 'Cards for what the business does.',
				'fields' => array_merge( array( array( 'k' => 'kicker', 'label' => 'Small line above heading', 'type' => 'text' ) ), $head, array(
					array( 'k' => 'items', 'label' => 'Services', 'type' => 'items', 'fields' => array(
						array( 'k' => 'icon', 'label' => 'Icon', 'type' => 'select', 'options' => array_combine( $icons, $icons ) ),
						array( 'k' => 'title', 'label' => 'Title', 'type' => 'text' ),
						array( 'k' => 'text', 'label' => 'Text', 'type' => 'textarea' ),
						array( 'k' => 'link', 'label' => 'Link', 'type' => 'link' ),
						array( 'k' => 'cta', 'label' => 'Link text (optional)', 'type' => 'text', 'ph' => 'Learn more' ),
						array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ),
					) ),
				) ),
			),
			'projects'      => array(
				'label'  => 'Projects',
				'desc'   => 'Photos of completed installations, edited under Site Studio → Projects.',
				'fields' => array_merge( $head, array(
					array( 'k' => 'limit', 'label' => 'How many (0 = all)', 'type' => 'number' ),
					array( 'k' => 'filters', 'label' => 'Show sector filters', 'type' => 'toggle' ),
				) ),
			),
			'steps'         => array(
				'label'  => 'How it works',
				'desc'   => 'Steps joined by a line.',
				'fields' => array_merge( $head, array(
					array( 'k' => 'items', 'label' => 'Steps', 'type' => 'items', 'fields' => array(
						array( 'k' => 'icon', 'label' => 'Icon', 'type' => 'select', 'options' => array_combine( $icons, $icons ) ),
						array( 'k' => 'title', 'label' => 'Title', 'type' => 'text' ),
						array( 'k' => 'text', 'label' => 'Text', 'type' => 'textarea' ),
					) ),
				) ),
			),
			'logos'         => array(
				'label'  => 'Clients and partners',
				'desc'   => 'Names or logos of clients and brands.',
				'fields' => array(
					array( 'k' => 'title', 'label' => 'Left heading', 'type' => 'text' ),
					array( 'k' => 'left', 'label' => 'Left items', 'type' => 'items', 'fields' => array( array( 'k' => 'name', 'label' => 'Name', 'type' => 'text' ), array( 'k' => 'logo', 'label' => 'Logo (optional)', 'type' => 'image' ) ) ),
					array( 'k' => 'title2', 'label' => 'Right heading', 'type' => 'text' ),
					array( 'k' => 'right', 'label' => 'Right items', 'type' => 'items', 'fields' => array( array( 'k' => 'name', 'label' => 'Name', 'type' => 'text' ), array( 'k' => 'logo', 'label' => 'Logo (optional)', 'type' => 'image' ) ) ),
				),
			),
			'text_image'    => array(
				'label'  => 'Text and photo',
				'desc'   => 'A story block beside a picture.',
				'fields' => array_merge(
					array( array( 'k' => 'kicker', 'label' => 'Small line above heading', 'type' => 'text' ), array( 'k' => 'title', 'label' => 'Heading', 'type' => 'text' ), array( 'k' => 'text', 'label' => 'Text', 'type' => 'richtext' ) ),
					$cta,
					array(
						array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ),
						array( 'k' => 'image2', 'label' => 'Second photo (optional)', 'type' => 'image' ),
						array( 'k' => 'side', 'label' => 'Photo side', 'type' => 'select', 'options' => array( 'right' => 'Right', 'left' => 'Left' ) ),
						array( 'k' => 'art', 'label' => 'Drawing instead of a photo', 'type' => 'select', 'options' => array( '' => 'None, use the photo', 'certificate' => 'Training certificate', 'security' => 'IT security and backup', 'cloud' => 'Microsoft cloud' ) ),
					)
				),
			),
			'columns'       => array(
				'label'  => 'Columns',
				'desc'   => 'Two to four short blocks, such as mission and vision.',
				'fields' => array_merge( array( array( 'k' => 'kicker', 'label' => 'Small line above heading', 'type' => 'text' ) ), $head, array(
					array( 'k' => 'items', 'label' => 'Columns', 'type' => 'items', 'fields' => array( array( 'k' => 'icon', 'label' => 'Icon (optional)', 'type' => 'select', 'options' => array_merge( array( '' => 'None' ), array_combine( $icons, $icons ) ) ), array( 'k' => 'title', 'label' => 'Title', 'type' => 'text' ), array( 'k' => 'text', 'label' => 'Text', 'type' => 'textarea' ) ) ),
				) ),
			),
			'stats'         => array(
				'label'  => 'Key figures',
				'desc'   => 'Large numbers with labels. Use real figures only.',
				'fields' => array( array( 'k' => 'items', 'label' => 'Figures', 'type' => 'items', 'fields' => array( array( 'k' => 'value', 'label' => 'Figure', 'type' => 'text' ), array( 'k' => 'label', 'label' => 'Label', 'type' => 'text' ) ) ) ),
			),
			'gallery'       => array(
				'label'  => 'Photo gallery',
				'desc'   => 'A grid of photos.',
				'fields' => array_merge( $head, array( array( 'k' => 'images', 'label' => 'Photos', 'type' => 'items', 'fields' => array( array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ), array( 'k' => 'caption', 'label' => 'Caption', 'type' => 'text' ) ) ) ) ),
			),
			'testimonials'  => array(
				'label'  => 'Customer reviews',
				'desc'   => 'Real quotes from real customers, with their permission.',
				'fields' => array_merge( $head, array( array( 'k' => 'items', 'label' => 'Reviews', 'type' => 'items', 'fields' => array( array( 'k' => 'quote', 'label' => 'Quote', 'type' => 'textarea' ), array( 'k' => 'name', 'label' => 'Name', 'type' => 'text' ), array( 'k' => 'role', 'label' => 'Place or business', 'type' => 'text' ) ) ) ) ),
			),
			'faq'           => array(
				'label'  => 'Questions and answers',
				'desc'   => 'Foldable FAQs.',
				'fields' => array_merge( $head, array( array( 'k' => 'items', 'label' => 'Questions', 'type' => 'items', 'fields' => array( array( 'k' => 'q', 'label' => 'Question', 'type' => 'text' ), array( 'k' => 'a', 'label' => 'Answer', 'type' => 'textarea' ) ) ) ) ),
			),
			'cta_band'      => array(
				'label'  => 'Call to action band',
				'desc'   => 'A bold band with buttons.',
				'fields' => array_merge( $head, $cta, array(
					array( 'k' => 'cta2_label', 'label' => 'Second button', 'type' => 'text' ),
					array( 'k' => 'cta2_link', 'label' => 'Second button link', 'type' => 'link' ),
					array( 'k' => 'color', 'label' => 'Colour', 'type' => 'select', 'options' => array( 'sun' => 'Sun orange', 'blue' => 'Brand blue' ) ),
					array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ),
					array( 'k' => 'callback', 'label' => 'Show a call-me-back form', 'type' => 'toggle' ),
				) ),
			),
			'savings'       => array(
				'label'  => 'Savings calculator',
				'desc'   => 'Visitors slide their monthly power bill and see the system size, cost and payback.',
				'fields' => array_merge( $head, array(
					array( 'k' => 'tariff', 'label' => 'Average power price, KES per kWh', 'type' => 'number' ),
					array( 'k' => 'kw_cost', 'label' => 'Installed cost per kW of panels and inverter, KES', 'type' => 'number' ),
					array( 'k' => 'kwh_cost', 'label' => 'Installed cost per kWh of lithium battery, KES', 'type' => 'number' ),
					array( 'k' => 'image', 'label' => 'Photo', 'type' => 'image' ),
				) ),
			),
			'contact'       => array(
				'label'  => 'Contact and quote form',
				'desc'   => 'Contact details beside the quote request form. Requests arrive in the Desk as leads.',
				'fields' => array_merge( $head, array( array( 'k' => 'map', 'label' => 'Google Maps embed link (optional)', 'type' => 'link' ) ) ),
			),
			'careers'       => array(
				'label'  => 'Careers: open roles and application form',
				'desc'   => 'Lists the open roles from the Desk (Careers) and the application form with CV upload. Applications arrive in the Desk, not by email.',
				'fields' => array_merge( array( array( 'k' => 'kicker', 'label' => 'Small line above heading', 'type' => 'text' ) ), $head, array(
					array( 'k' => 'empty', 'label' => 'Text when no role is open', 'type' => 'text' ),
				) ),
			),
			'enquiry'       => array(
				'label'  => 'Enquiry form',
				'desc'   => 'A form for IT enquiries, transport requests or training applications. Each arrives in the Desk, marked by type.',
				'fields' => array_merge( array( array( 'k' => 'kicker', 'label' => 'Small line above heading', 'type' => 'text' ) ), $head, array(
					array( 'k' => 'image', 'label' => 'Photo beside the form (optional)', 'type' => 'image' ),
					array( 'k' => 'form', 'label' => 'Form', 'type' => 'select', 'options' => array( 'it' => 'IT enquiry', 'transport' => 'Transport request', 'training' => 'Training application' ) ),
					array( 'k' => 'next_title', 'label' => 'Heading beside the form', 'type' => 'text' ),
					array( 'k' => 'items', 'label' => 'Points beside the form', 'type' => 'items', 'fields' => array( array( 'k' => 'title', 'label' => 'Bold line', 'type' => 'text' ), array( 'k' => 'text', 'label' => 'Text', 'type' => 'text' ) ) ),
				) ),
			),
			'certs'         => array(
				'label'  => 'Certifications',
				'desc'   => 'The ISO certifications from Settings, as a banner.',
				'fields' => array( array( 'k' => 'title', 'label' => 'Heading', 'type' => 'text' ) ),
			),
			'paycard'       => array(
				'label'  => 'How to pay',
				'desc'   => 'M-Pesa Paybill and bank accounts from Settings.',
				'fields' => array_merge( array( array( 'k' => 'kicker', 'label' => 'Small line above heading', 'type' => 'text' ) ), $head ),
			),
			'video'         => array(
				'label'  => 'Video',
				'desc'   => 'A YouTube video.',
				'fields' => array_merge( $head, array( array( 'k' => 'url', 'label' => 'YouTube link', 'type' => 'link' ) ) ),
			),
			'rich_text'     => array(
				'label'  => 'Text',
				'desc'   => 'Formatted paragraphs, lists and links.',
				'fields' => array( array( 'k' => 'title', 'label' => 'Heading', 'type' => 'text' ), array( 'k' => 'text', 'label' => 'Text', 'type' => 'richtext' ) ),
			),
		);
	}

	/* ========================================================== defaults */

	/** A section with a fixed id, so the same section is never added twice. */
	private static function fixed( $id, $type, $props, $on = 1 ) {
		return array( 'id' => $id, 'type' => $type, 'on' => $on, 'props' => $props );
	}

	/** IT solutions, training and logistics: pages and sections added for IT, transport and training. */
	public static function it_page() {
		$svc = array(
			array( 'icon' => 'lock', 'title' => 'Cybersecurity', 'text' => 'Sophos firewalls and endpoint protection that keep your network, devices and data safe.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'cloud', 'title' => 'Cloud backup and data protection', 'text' => 'Acronis backup for servers, computers and Microsoft 365, so your data can be restored when you need it.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'apps', 'title' => 'Microsoft cloud solutions', 'text' => 'Microsoft 365 and Azure through the Microsoft CSP programme: licences, set-up and migration.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'support', 'title' => 'IT consultancy and support', 'text' => 'Advice on the right technology for your business, then support for your team when they need it.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'cctv', 'title' => 'CCTV, surveillance and access control', 'text' => 'Cameras, recording and door access for offices, homes and sites, including solar-powered CCTV.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'chip', 'title' => 'Artificial intelligence', 'text' => 'AI tools for your business, from advice to set-up.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'vr', 'title' => 'Virtual reality', 'text' => 'Virtual reality solutions, from advice to set-up.', 'link' => '#it', 'cta' => 'Ask about this' ),
			array( 'icon' => 'server', 'title' => 'IT hardware, networking and infrastructure', 'text' => 'HP computers, servers and networking, plus satellite internet (Starlink) set-up.', 'link' => '#it', 'cta' => 'Ask about this' ),
		);
		$steps = array(
			array( 'icon' => 'bulb', 'title' => 'Consult', 'text' => 'We learn how your business works and what it needs.' ),
			array( 'icon' => 'kit', 'title' => 'Supply', 'text' => 'We source the right hardware, software and licences.' ),
			array( 'icon' => 'tools', 'title' => 'Implement', 'text' => 'We install and set everything up.' ),
			array( 'icon' => 'lock', 'title' => 'Secure', 'text' => 'We protect your systems and data.' ),
			array( 'icon' => 'cable', 'title' => 'Integrate', 'text' => 'We make new and existing systems work together.' ),
			array( 'icon' => 'support', 'title' => 'Support', 'text' => 'We stay on hand when your team needs help.' ),
		);
		return array(
			'title'    => 'IT solutions',
			'seo'      => 'IT solutions: cybersecurity, cloud backup, Microsoft 365 and IT support | Dynamic Smart Systems',
			'desc'     => 'Sophos cybersecurity, Acronis cloud backup, Microsoft cloud, IT consultancy and support, CCTV and access control, and HP hardware for businesses in Kenya.',
			'sections' => array(
				self::fixed( 'it-hero', 'page_hero', array( 'kicker' => 'IT solutions', 'title' => "We don't just sell IT products.", 'text' => "We consult, supply, implement, secure, integrate and support technology solutions based on each client's business needs.", 'style' => 'network', 'cta_label' => 'Talk to an IT consultant', 'cta_link' => '#it' ) ),
				self::fixed( 'it-services', 'services', array( 'kicker' => 'What we do', 'title' => 'IT services for your business', 'text' => "Dynamic Cloud's IT services are now provided by Dynamic Smart Systems.", 'items' => $svc ) ),
				self::fixed( 'it-security', 'text_image', array( 'kicker' => 'Security and backup', 'title' => 'Protected, with a backup to fall back on', 'text' => '<p>A firewall at the door and protection on every device help keep threats out. If something does go wrong, a recent backup gets your business working again.</p><p>We set up both, with Sophos and Acronis, and stay on hand when you need us.</p>', 'art' => 'security', 'side' => 'right', 'cta_label' => 'Ask about this', 'cta_link' => '#it' ) ),
				self::fixed( 'it-cloud', 'text_image', array( 'kicker' => 'Microsoft cloud', 'title' => 'Microsoft 365 and Azure, set up for you', 'text' => '<p>Licences, set-up and migration through the Microsoft CSP programme, so your email and files move across with you.</p>', 'art' => 'cloud', 'side' => 'left', 'cta_label' => 'Ask about this', 'cta_link' => '#it' ) ),
				self::fixed( 'it-steps', 'steps', array( 'title' => 'How we work', 'text' => '', 'items' => $steps ) ),
				self::fixed( 'it-brands', 'logos', array( 'title' => 'Brands we work with', 'left' => array( array( 'name' => 'Microsoft' ), array( 'name' => 'Sophos' ), array( 'name' => 'Acronis' ), array( 'name' => 'HP' ) ), 'title2' => '', 'right' => array() ) ),
				self::fixed( 'it-form', 'enquiry', array( 'kicker' => 'Talk to us', 'title' => 'Talk to an IT consultant', 'text' => 'Tell us about your setup and we will advise on what fits.', 'form' => 'it', 'next_title' => 'What happens next', 'items' => array( array( 'title' => 'We call you', 'text' => 'To understand your setup and what you need.' ), array( 'title' => 'We advise', 'text' => 'The right solution for your business and budget.' ), array( 'title' => 'We quote', 'text' => 'An itemised quote before any work starts.' ) ) ) ),
			),
		);
	}

	public static function training_page() {
		$learn = array(
			array( 'icon' => 'bulb', 'title' => 'Site survey and sizing', 'text' => 'Assessing a site and sizing a system to the load.' ),
			array( 'icon' => 'panel', 'title' => 'Solar PV installation', 'text' => 'Mounting panels, wiring, inverters and batteries.' ),
			array( 'icon' => 'heater', 'title' => 'Water heating, pumps and lighting', 'text' => 'Solar water heaters, pumps, street and flood lights.' ),
			array( 'icon' => 'tools', 'title' => 'Maintenance and fault finding', 'text' => 'Keeping systems running and tracing faults.' ),
			array( 'icon' => 'cctv', 'title' => 'CCTV, networking and IT support', 'text' => 'Cameras, networks and supporting users.' ),
			array( 'icon' => 'shield', 'title' => 'Safety and PPE', 'text' => 'Working safely at height and with electricity.' ),
			array( 'icon' => 'support', 'title' => 'Customer handover', 'text' => 'Testing a system, explaining it and handing it over.' ),
		);
		return array(
			'title'    => 'Training',
			'seo'      => 'Hands-on technical training in solar and IT | Dynamic Smart Systems',
			'desc'     => 'Three months of hands-on technical training in solar and IT work for technicians from school and technical colleges.',
			'sections' => array(
				self::fixed( 'training-hero', 'page_hero', array( 'kicker' => 'Training', 'title' => 'Hands-on technical training', 'text' => 'Three months learning how everything is done, alongside our solar and IT teams.', 'style' => 'figure', 'fact' => '3 months', 'track' => array( array( 'icon' => 'tools', 'title' => 'Month 1', 'text' => 'Tools and safety' ), array( 'icon' => 'panel', 'title' => 'Month 2', 'text' => 'On site' ), array( 'icon' => 'shield', 'title' => 'Month 3', 'text' => 'Supervised work' ), array( 'icon' => 'cap', 'title' => 'Finish', 'text' => 'Certificate' ) ), 'cta_label' => 'Apply now', 'cta_link' => '#training' ) ),
				self::fixed( 'training-who', 'text_image', array( 'kicker' => 'Who it is for', 'title' => 'Learn the work by doing it', 'text' => '<p>For technicians from school and technical colleges, aged 18 and over.</p><p>You learn hands-on how every job is done, with our trainers.</p>', 'image' => 'soko:seed/team-roof.jpg', 'side' => 'right', 'cta_label' => 'Apply now', 'cta_link' => '#training' ) ),
				self::training_programmes(),
				self::fixed( 'training-live', 'video', array( 'kicker' => 'Live sessions', 'title' => 'Watch our latest session', 'text' => 'Live talks on solar and IT, such as what a server does and how to look after a solar system.', 'url' => '' ) ),
				self::training_alumni(),
				self::fixed( 'training-learn', 'columns', array( 'kicker' => 'The programme', 'title' => 'What you learn', 'text' => 'How everything is done across our solar and IT work.', 'items' => $learn ) ),
				self::fixed( 'training-steps', 'steps', array( 'title' => 'How the three months run', 'text' => '', 'items' => array(
					array( 'icon' => 'tools', 'title' => 'Month 1: tools and safety', 'text' => 'Tools, equipment and safe working, before going on site.' ),
					array( 'icon' => 'panel', 'title' => 'Month 2: on site with our teams', 'text' => 'Working alongside our technicians on real installations.' ),
					array( 'icon' => 'shield', 'title' => 'Month 3: supervised work', 'text' => 'Doing the work yourself under supervision, then a practical assessment.' ),
				) ) ),
				self::fixed( 'training-end', 'text_image', array( 'kicker' => 'At the end', 'title' => 'A certificate of completion', 'text' => '<p>Finish the three months and the practical assessment, and you receive a certificate of completion from Dynamic Smart Systems.</p><p>Intake dates and any costs are shared when we contact you.</p>', 'art' => 'certificate', 'side' => 'left' ) ),
				self::fixed( 'training-faq', 'faq', array( 'title' => 'Common questions', 'text' => '', 'items' => array( array( 'q' => 'When is the next intake?', 'a' => '' ), array( 'q' => 'Is there a fee?', 'a' => '' ), array( 'q' => 'What should I bring?', 'a' => '' ), array( 'q' => 'Where does the training take place?', 'a' => '' ) ) ), 0 ),
				self::fixed( 'training-form', 'enquiry', array( 'kicker' => 'Join the programme', 'title' => 'Apply', 'text' => 'Tell us about yourself and we will contact you about the next intake.', 'form' => 'training', 'next_title' => 'What happens next', 'items' => array( array( 'title' => 'We call you', 'text' => 'To talk about the training and the next intake.' ), array( 'title' => 'We confirm your place', 'text' => 'If there is a place for you, we agree your start date.' ), array( 'title' => 'You start', 'text' => 'On the agreed intake date.' ) ) ) ),
			),
		);
	}

	/** Careers: open roles kept in the Desk, and applications that land in the Desk with the CV. */
	public static function careers_page() {
		return array(
			'title'    => 'Careers',
			'seo'      => 'Careers: solar technicians, engineers and sales jobs | Dynamic Smart Systems',
			'desc'     => 'Open roles at Dynamic Smart Systems for solar technicians, engineers and sales staff. Apply online in a few minutes.',
			'sections' => array(
				self::fixed( 'careers-hero', 'page_hero', array( 'kicker' => 'Careers', 'title' => 'Work with our solar and IT team', 'text' => 'We hire technicians, engineers and sales staff who take pride in safe, careful work. See the open roles and apply in a few minutes.', 'style' => 'split', 'image' => 'soko:seed/team-crew.jpg', 'cta_label' => 'See open roles', 'cta_link' => '#roles' ) ),
				self::fixed( 'careers-roles', 'careers', array( 'kicker' => 'Open roles', 'title' => 'Jobs at Dynamic Smart Systems', 'text' => 'Choose a role, then send your application with your CV. It goes straight to our team.', 'empty' => 'No roles are open right now. Send your details and CV, and we will call you when a technician role opens.' ) ),
				self::fixed( 'careers-why', 'columns', array( 'kicker' => 'Working here', 'title' => 'What the work is like', 'text' => '', 'items' => array(
					array( 'icon' => 'panel', 'title' => 'Real projects', 'text' => 'Hotels, schools, farms, bakeries and homes across Kenya.' ),
					array( 'icon' => 'shield', 'title' => 'Safety first', 'text' => 'Protective gear and safe-working procedures on every site.' ),
					array( 'icon' => 'tools', 'title' => 'Learn on the job', 'text' => 'Work alongside experienced engineers on solar and IT systems.' ),
				) ) ),
				self::fixed( 'careers-steps', 'steps', array( 'title' => 'How hiring works', 'text' => '', 'items' => array(
					array( 'icon' => 'support', 'title' => 'Apply online', 'text' => 'Fill in the form and attach your CV.' ),
					array( 'icon' => 'bulb', 'title' => 'We review every application', 'text' => 'Our team reads each one against the role.' ),
					array( 'icon' => 'tools', 'title' => 'Interview', 'text' => 'Shortlisted applicants are called for an interview.' ),
					array( 'icon' => 'shield', 'title' => 'Offer', 'text' => 'We call the successful applicant with an offer.' ),
				) ) ),
			),
		);
	}

	/** The four programmes on the Training page. Fees are never shown; people ask and are told. */
	public static function training_programmes() {
		$wa = function ( $what ) {
			$n = preg_replace( '/\D/', '', (string) soko_setting( 'whatsapp', '254712936685' ) );
			return 'https://wa.me/' . $n . '?text=' . rawurlencode( 'Hello, I would like to know more about ' . $what . '.' );
		};
		return self::fixed( 'training-programmes', 'services', array( 'kicker' => 'Training and community', 'title' => 'Our programmes', 'text' => 'Call, WhatsApp or email us to learn more about any of them.', 'items' => array(
			array( 'icon' => 'tools', 'title' => 'Hands-on technical training', 'text' => 'Three months at our offices, learning hands-on how every job is done. Bring your academic certificates and testimonials when you apply. Safety gear and a certificate of completion are provided.', 'link' => '#training', 'cta' => 'Apply now' ),
			array( 'icon' => 'support', 'title' => 'Training of trainers', 'text' => 'For people who will train others in solar and IT work.', 'link' => $wa( 'training of trainers' ), 'cta' => 'Ask about this' ),
			array( 'icon' => 'chip', 'title' => 'Digital and AI skills for community groups', 'text' => 'Practical sessions for groups such as women\'s groups on using phones and simple AI tools.', 'link' => $wa( 'digital and AI skills for community groups' ), 'cta' => 'Ask about this' ),
			array( 'icon' => 'bulb', 'title' => 'Live sessions and podcast', 'text' => 'Live talks and conversations on solar and IT, open to everyone.', 'link' => '#live', 'cta' => 'Watch', 'needs' => 'live_channel' ),
		) ) );
	}

	/** After-sales support: what the company is known for. */
	/** For other solar companies: their customers call our support line; we handle it and keep them informed. */
	public static function partner_support() {
		return self::fixed( 'services-partners', 'enquiry', array( 'kicker' => 'For solar companies', 'title' => 'A support line for your customers', 'text' => 'Register the systems you install and your customers get our 24/7 support line, a QR label with their warranty, and technicians who come back when something goes wrong. You are told about every call.', 'form' => 'partner', 'next_title' => 'How it works', 'items' => array( array( 'title' => 'You register each installation', 'text' => 'Customer, system, serial numbers and warranties, in a few minutes.' ), array( 'title' => 'Your customer calls us or scans the label', 'text' => 'We log it, fix it by phone or visit, and keep the history.' ), array( 'title' => 'You see every ticket', 'text' => 'A monthly report of calls, visits and time to fix.' ) ) ) );
	}

	/** Words from trainees who finished and agreed to be quoted; the section stays hidden until there is one. */
	public static function training_alumni() {
		return self::fixed( 'training-alumni', 'testimonials', array( 'kicker' => 'Our trainees', 'title' => 'In their own words', 'items' => array() ) );
	}

	public static function support_band( $id ) {
		return self::fixed( $id, 'columns', array( 'kicker' => 'Aftercare', 'title' => "Support that doesn't disappear", 'text' => "We don't just sell parts, we deliver working systems: designed, supplied, installed and then looked after.", 'items' => array(
			array( 'icon' => 'support', 'title' => 'Calls answered 24/7', 'text' => 'Our support line is answered day and night.' ),
			array( 'icon' => 'tools', 'title' => 'Back on site when needed', 'text' => 'When something goes wrong, our technicians come back and fix it.' ),
			array( 'icon' => 'shield', 'title' => 'One team throughout', 'text' => 'The team that installs your system is the team that supports it.' ),
		) ) );
	}

	/** Certification banner, from the certifications in Settings. */
	public static function certs_band( $id ) {
		return self::fixed( $id, 'certs', array( 'title' => 'Certified management systems' ) );
	}

	/** How to pay: Paybill and bank accounts, from Settings. */
	public static function paycard( $id ) {
		return self::fixed( $id, 'paycard', array( 'kicker' => 'Paying us', 'title' => 'How to pay', 'text' => 'Use your invoice number as the reference.' ) );
	}

	public static function training_band( $id ) {
		return self::fixed( $id, 'text_image', array( 'kicker' => 'Training', 'title' => 'Hands-on technical training', 'text' => '<p>Three months learning how everything is done, alongside our solar and IT teams. For technicians from school and technical colleges.</p>', 'cta_label' => 'See the training', 'cta_link' => '/training/', 'art' => 'certificate', 'side' => 'left' ) );
	}

	public static function logistics_item() {
		return array( 'icon' => 'truck', 'title' => 'Logistics and transport', 'text' => 'Safe transport of solar equipment and project materials, with loading and offloading handled by our own team.', 'link' => '/contact/', 'cta' => 'Learn more' );
	}

	public static function transport_section() {
		return self::fixed( 'services-transport', 'enquiry', array( 'kicker' => 'Logistics', 'title' => 'Transport for solar products', 'text' => 'We transport solar products with our own truck. Tell us what needs moving and where.', 'form' => 'transport', 'next_title' => 'What happens next', 'items' => array( array( 'title' => 'We call you', 'text' => 'To confirm the load, the route and the date.' ), array( 'title' => 'We quote', 'text' => 'A price for the trip before anything moves.' ) ) ) );
	}

	public static function default_site() {
		$img = 'soko:seed/';
		$sec = function ( $type, $props ) {
			return array( 'id' => substr( md5( $type . wp_json_encode( $props ) . wp_rand() ), 0, 8 ), 'type' => $type, 'on' => 1, 'props' => $props );
		};
		$services = array(
			array( 'icon' => 'panel', 'image' => 'soko:seed/team-roof.jpg', 'title' => 'Solar PV systems', 'text' => 'On-grid, off-grid and hybrid systems for homes, businesses and institutions, sized to how you use power.', 'link' => '/shop/kits/' ),
			array( 'icon' => 'heater', 'image' => 'soko:seed/team-heater.jpg', 'title' => 'Solar water heating', 'text' => 'Pressurised heaters from 150 to 300 litres, supplied, installed and tested.', 'link' => '/shop/heaters/' ),
			array( 'icon' => 'pump', 'image' => 'soko:seed/proj-baraka.jpg', 'title' => 'Borehole solarisation', 'text' => 'Pumps and pumping inverters that run boreholes and farm machinery on sunshine.', 'link' => '/shop/pumps/' ),
			array( 'icon' => 'street', 'image' => 'soko:seed/team-street.jpg', 'title' => 'Solar lighting', 'text' => 'Floodlights and street lights for compounds, estates, schools and farms.', 'link' => '/shop/street/' ),
			array( 'icon' => 'battery', 'image' => 'soko:seed/proj-bunyore.jpg', 'title' => 'Power backup', 'text' => 'Lithium storage and inverters that keep you running through blackouts.', 'link' => '/shop/lithium/' ),
			array( 'icon' => 'cctv', 'image' => 'soko:stock/smart-panel.jpg', 'title' => 'IT solutions', 'text' => 'Cybersecurity, cloud backup, Microsoft 365, IT support and CCTV, with Microsoft, Sophos, Acronis and HP.', 'link' => '/it-solutions/' ),
		);
		$services[] = self::logistics_item();
		$steps = array(
			array( 'icon' => 'bulb', 'title' => 'Consultation', 'text' => 'Tell us what you want to power. We advise for free by phone or WhatsApp, and book a site survey when a visit is needed.' ),
			array( 'icon' => 'tools', 'title' => 'Survey and design', 'text' => 'Our engineers check your roof, wiring and usage, then size the system.' ),
			array( 'icon' => 'panel', 'title' => 'Installation', 'text' => 'EPRA-licensed technicians install, test and hand over, usually in one to two days.' ),
			array( 'icon' => 'shield', 'title' => 'Aftercare', 'text' => 'Monitoring, cleaning and maintenance keep your system at full output.' ),
		);
		$cta = array( 'title' => 'Not sure which system you need?', 'text' => 'Talk to an engineer at no cost. If a site visit is needed, the survey fee is deducted from your system when you go ahead, and you get a fixed quote with installation.', 'cta_label' => 'Book a site survey', 'cta_link' => '/product/site-survey-and-system-design/', 'cta2_label' => 'Calculate my system', 'cta2_link' => '/planner/', 'color' => 'sun' );
		return array(
			'brand'    => array( 'primary' => '#1b4f9e', 'accent' => '#f7941d', 'deep' => '#1d2156', 'head_font' => 'Poppins', 'body_font' => 'Inter', 'logo' => 'soko:img/dss-logo.png', 'radius' => 18 ),
			'header'   => array(
				'announce'    => 'Free sizing advice by phone or WhatsApp',
				'announce_on' => 1,
				'menu'        => array(
					array( 'label' => 'Solar kits', 'link' => '/shop/kits/', 'cats' => 'kits', 'promo' => 'planner' ),
					array( 'label' => 'Solar panels', 'link' => '/shop/panels/', 'cats' => 'panels', 'promo' => 'planner' ),
					array( 'label' => 'Inverters', 'link' => '/shop/hybrid/', 'cats' => 'hybrid,gridtie', 'promo' => 'planner' ),
					array( 'label' => 'Batteries', 'link' => '/shop/lithium/', 'cats' => 'lithium,gel,stations,car', 'promo' => 'planner' ),
					array( 'label' => 'Water heating & pumps', 'link' => '/shop/heaters/', 'cats' => 'heaters,pumps', 'promo' => 'install' ),
					array( 'label' => 'Lighting & CCTV', 'link' => '/shop/flood/', 'cats' => 'flood,street,cctv', 'promo' => 'install' ),
					array( 'label' => 'Accessories', 'link' => '/shop/acc/', 'cats' => 'acc', 'promo' => 'install' ),
					array( 'label' => 'Services', 'link' => '/services/' ),
					array( 'label' => 'IT solutions', 'link' => '/it-solutions/' ),
				),
				'utility'     => array(
					array( 'label' => 'About us', 'link' => '/about/' ),
					array( 'label' => 'Projects', 'link' => '/projects/' ),
					array( 'label' => 'Training', 'link' => '/training/' ),
					array( 'label' => 'Blog', 'link' => '/blog/' ),
					array( 'label' => 'Contact', 'link' => '/contact/' ),
				),
				'cta_label'   => 'Request a quote',
				'cta_link'    => '/contact/',
			),
			'footer'   => array(
				'about' => 'Solar solutions and IT consultancy. Designed, supplied, installed and maintained by EPRA-licensed technicians and engineers.',
				'note'  => 'Think solar, think Dynamic.',
			),
			'projects' => array(
				array( 'name' => 'The Hydeout Hotel', 'place' => 'Kisumu', 'size' => '70 kW', 'type' => 'Grid-tied with backup', 'sector' => 'Hospitality', 'img' => $img . 'proj-hydeout.jpg' ),
				array( 'name' => 'Karen Oasis Hotel', 'place' => 'Nairobi', 'size' => '60 kW', 'type' => 'Solar PV', 'sector' => 'Hospitality', 'img' => $img . 'proj-karen.jpg' ),
				array( 'name' => 'Bunyore Girls High School', 'place' => 'Vihiga', 'size' => '16 kW · 23 kWh', 'type' => 'Hybrid, phase 2', 'sector' => 'Education', 'img' => $img . 'proj-bunyore.jpg' ),
				array( 'name' => 'Baraka Farm', 'place' => 'Kangundo', 'size' => '15 kW', 'type' => 'Borehole and farm machinery solarisation', 'sector' => 'Agriculture', 'img' => $img . 'proj-baraka.jpg' ),
				array( 'name' => 'Nairobi International School', 'place' => 'Nairobi', 'size' => '12 kW', 'type' => 'Hybrid, kindergarten', 'sector' => 'Education', 'img' => $img . 'proj-nis.jpg' ),
				array( 'name' => 'Private residence', 'place' => 'Nairobi', 'size' => '15 kW', 'type' => 'Hybrid with solar water heating', 'sector' => 'Homes', 'img' => $img . 'proj-domestic.jpg' ),
				array( 'name' => 'Hoho Farm', 'place' => 'Kisumu', 'size' => '10 kW', 'type' => 'Hybrid', 'sector' => 'Agriculture', 'img' => $img . 'proj-hoho.jpg' ),
				array( 'name' => 'Lukundo Bakery', 'place' => 'Voi', 'size' => '10 kW', 'type' => 'Hybrid', 'sector' => 'Business', 'img' => $img . 'proj-lukundo.jpg' ),
			),
			'pages'    => array(
				'home'     => array(
					'title'    => 'Home',
					'seo'      => 'Solar systems, batteries, water heaters and pumps in Kenya | Dynamic Smart Systems',
					'desc'     => 'Buy solar kits, panels, lithium batteries, inverters, water heaters and pumps online with easy payment. Installed by EPRA-licensed engineers.',
					'sections' => array(
						$sec( 'hero_carousel', array( 'autoplay' => 1, 'slides' => array(
							array( 'tab' => 'Homes', 'kicker' => 'Home solar kits', 'title' => 'Stay powered through every blackout', 'text' => 'Panels, inverter and lithium battery in one kit, priced with installation.', 'cta_label' => 'Shop home kits', 'cta_link' => '/shop/kits/', 'cta2_label' => 'Calculate my system', 'cta2_link' => '/planner/', 'image' => 'soko:stock/home-family.jpg', 'fact' => '3–10 kW', 'fact_text' => 'complete home kits' ),
							array( 'tab' => 'Businesses', 'kicker' => 'Commercial and institutional', 'title' => 'Cut your power bill, keep your business running', 'text' => 'Hybrid and grid-tied systems for hotels, schools, farms and offices, from a 10 kW bakery to a 70 kW hotel.', 'cta_label' => 'Request a quote', 'cta_link' => '/contact/', 'cta2_label' => 'See our projects', 'cta2_link' => '/projects/', 'image' => 'soko:stock/business-team.jpg', 'fact' => '70 kW', 'fact_text' => 'largest hotel install' ),
							array( 'tab' => 'Installation', 'kicker' => 'Design, supply and install', 'title' => 'One team, from site survey to switch-on', 'text' => 'We design, supply, install and commission every system, then stay with you through warranty and aftercare.', 'cta_label' => 'Book a site survey', 'cta_link' => '/product/site-survey-and-system-design/', 'cta2_label' => 'Our services', 'cta2_link' => '/services/', 'image' => 'soko:stock/installer-roof.jpg', 'fact' => 'EPRA', 'fact_text' => 'licensed technicians' ),
							array( 'tab' => 'Smart systems', 'kicker' => 'Power backup, CCTV and IT', 'title' => 'Backup power, security and IT support', 'text' => 'Solar CCTV, street and flood lighting, power backup and IT consultancy for homes, offices and institutions.', 'cta_label' => 'Shop CCTV and lighting', 'cta_link' => '/shop/cctv/', 'cta2_label' => 'Talk to an engineer', 'cta2_link' => '/contact/', 'image' => 'soko:stock/smart-panel.jpg' ),
						) ) ),
						$sec( 'trust_strip', array( 'items' => array(
							array( 'icon' => 'shield', 'title' => 'EPRA-licensed', 'text' => 'technicians and engineers' ),
							array( 'icon' => 'battery', 'title' => 'Easy payment', 'text' => 'official receipt for every payment' ),
							array( 'icon' => 'kit', 'title' => 'Countrywide delivery', 'text' => 'and installation' ),
							array( 'icon' => 'tools', 'title' => 'Aftercare', 'text' => 'maintenance visits' ),
						) ) ),
						$sec( 'categories', array( 'title' => 'Shop by category', 'text' => 'Panels, inverters, batteries, water heating, lighting and more, with prices shown.' ) ),
						$sec( 'products', array( 'title' => 'Popular products', 'text' => 'Every product shows its specifications, what it can power, warranty and installation cost.', 'source' => 'featured', 'limit' => 8, 'tabs' => 1 ) ),
						$sec( 'savings', array( 'title' => 'What could solar save you?', 'text' => 'Slide to your monthly electricity bill and see the system you need and how soon it pays for itself.', 'image' => $img . 'proj-lukundo.jpg' ) ),
						$sec( 'services', array( 'title' => 'Solar solutions and IT consultancy', 'text' => 'Designed, supplied, installed and maintained by one team of EPRA-licensed technicians and engineers.', 'items' => $services ) ),
						$sec( 'projects', array( 'title' => 'Recent projects', 'text' => 'From a 10 kW bakery in Voi to a 70 kW hotel in Kisumu.', 'limit' => 4 ) ),
						$sec( 'steps', array( 'title' => 'How we work', 'text' => 'Clear steps, one point of contact, no surprises on price.', 'items' => $steps ) ),
						self::support_band( 'home-support' ),
						self::training_band( 'home-training' ),
						self::certs_band( 'home-certs' ),
						$sec( 'logos', array( 'title' => 'Trusted by', 'left' => array( array( 'name' => 'Radbone Clark' ), array( 'name' => 'Printpak' ), array( 'name' => 'Lindberg Holidays' ), array( 'name' => 'The Hydeout Hotel' ), array( 'name' => 'Karen Oasis Hotel' ), array( 'name' => 'Bunyore Girls High School' ) ), 'title2' => 'Brands we install', 'right' => array( array( 'name' => 'JA Solar' ), array( 'name' => 'Victron Energy' ), array( 'name' => 'Lithium Valley' ), array( 'name' => 'Chloride Exide' ) ) ) ),
						$sec( 'cta_band', array_merge( $cta, array( 'image' => $img . 'team-street.jpg', 'callback' => 1 ) ) ),
					),
				),
				'services' => array(
					'title'    => 'Services',
					'seo'      => 'Solar installation, water heating, borehole solarisation and IT services | Dynamic Smart Systems',
					'desc'     => 'Solar PV design and installation, solar water heating, borehole solarisation, solar lighting, power backup and IT consultancy across Kenya.',
					'sections' => array(
						$sec( 'page_hero', array( 'title' => 'Everything solar, from one team', 'text' => 'We design, supply, install and maintain. One point of contact from the first survey to the final switch-on.', 'style' => 'photo', 'image' => $img . 'team-roof.jpg', 'cta_label' => 'Book a site survey', 'cta_link' => '/contact/' ) ),
						$sec( 'services', array( 'title' => 'Our services', 'text' => '', 'items' => $services ) ),
						$sec( 'text_image', array( 'kicker' => 'Water for farms and homes', 'title' => 'Borehole and farm solarisation', 'text' => '<p>Diesel pumps are expensive to run and break down when you need water most. We size a solar pump or a pumping inverter for your borehole depth and daily water need, so your tank fills every sunny day.</p><p>We also solarise farm machinery and cold rooms.</p>', 'image' => $img . 'proj-baraka.jpg', 'side' => 'right', 'cta_label' => 'See pumps', 'cta_link' => '/shop/pumps/' ) ),
						$sec( 'text_image', array( 'kicker' => 'Hot water', 'title' => 'Solar water heating', 'text' => '<p>Pressurised flat-plate heaters with stainless steel tanks, from 150 to 300 litres. We install, pressure-test and hand over, with an electric backup for cloudy days.</p>', 'image' => $img . 'team-heater.jpg', 'side' => 'left', 'cta_label' => 'See water heaters', 'cta_link' => '/shop/heaters/' ) ),
						$sec( 'steps', array( 'title' => 'How we work', 'text' => '', 'items' => $steps ) ),
						self::transport_section(),
						$sec( 'cta_band', $cta ),
					),
				),
				'projects' => array(
					'title'    => 'Projects',
					'seo'      => 'Solar projects: hotels, schools, farms and homes | Dynamic Smart Systems',
					'desc'     => 'Solar installations delivered by Dynamic Smart Systems across Kenya.',
					'sections' => array(
						$sec( 'page_hero', array( 'title' => 'Projects we have delivered', 'text' => 'Hotels, schools, farms, bakeries and homes across Kenya, designed and installed by our own engineers.', 'style' => 'mosaic' ) ),
						$sec( 'projects', array( 'title' => '', 'text' => '', 'limit' => 0, 'filters' => 1 ) ),
						$sec( 'cta_band', array_merge( $cta, array( 'title' => 'Planning a project like these?', 'color' => 'blue' ) ) ),
					),
				),
				'about'    => array(
					'title'    => 'About',
					'seo'      => 'About Dynamic Smart Systems | Solar solutions and IT consultancy, Nairobi',
					'desc'     => 'Dynamic Smart Systems designs, supplies, installs and maintains solar systems across East Africa.',
					'sections' => array(
						$sec( 'page_hero', array( 'title' => 'Think solar, think Dynamic', 'text' => 'Solar solutions and IT consultancy from Nairobi, for homes, businesses, farms and institutions across East Africa.', 'style' => 'split', 'image' => $img . 'team-crew.jpg' ) ),
						$sec( 'text_image', array( 'kicker' => 'Our story', 'title' => 'One team from first survey to final switch-on', 'text' => '<p>We design, install and maintain solar and IT systems for homes, businesses, farms and institutions, sized to how each client actually uses power.</p><p>Our technicians and engineers are licensed by EPRA. We install proven brands such as Victron, JA Solar and Lithium Valley, and quote a fixed price before any work starts.</p>', 'image' => $img . 'team-roof.jpg', 'image2' => $img . 'team-street.jpg', 'side' => 'right', 'cta_label' => 'See our projects', 'cta_link' => '/projects/' ) ),
						$sec( 'columns', array( 'title' => 'What drives us', 'text' => '', 'items' => array(
							array( 'title' => 'Our mission', 'text' => 'To offer an all-in-one, customised solution: solar PV on and off grid, solar water heating, solar lighting, borehole solarisation and power backup.' ),
							array( 'title' => 'Our vision', 'text' => 'To provide solar for productive use and become East Africa\'s favourite solar solution provider, customer-centred and cost-effective.' ),
							array( 'title' => 'Our approach', 'text' => 'Customised, high-quality solar solutions with advanced technology and expert support for sustainable energy.' ),
						) ) ),
						self::training_band( 'about-training' ),
						self::certs_band( 'about-certs' ),
						$sec( 'gallery', array( 'title' => 'Our team in action', 'text' => '', 'images' => array(
							array( 'image' => $img . 'team-heater.jpg', 'caption' => 'Rooftop solar water heater testing' ),
							array( 'image' => $img . 'team-roof.jpg', 'caption' => 'Arranging panels on a roof' ),
							array( 'image' => $img . 'team-street.jpg', 'caption' => 'Installing solar street lights' ),
							array( 'image' => $img . 'team-crew.jpg', 'caption' => 'Our EPRA-licensed crew' ),
						) ) ),
						$sec( 'cta_band', $cta ),
					),
				),
				'contact'  => array(
					'title'    => 'Contact',
					'seo'      => 'Contact Dynamic Smart Systems | Get a solar quote',
					'desc'     => 'Request a solar quote or book a site survey. Call or WhatsApp 0712 936 685.',
					'sections' => array(
						$sec( 'page_hero', array( 'title' => 'Get a quote or book a site survey', 'text' => 'Tell us what you need powered or installed, and an engineer will get back to you with advice and a quote.', 'style' => 'actions' ) ),
						$sec( 'contact', array( 'title' => '', 'text' => '' ) ),
						self::paycard( 'contact-pay' ),
						$sec( 'faq', array( 'title' => 'Common questions', 'text' => '', 'items' => array(
							array( 'q' => 'Do you install outside Nairobi?', 'a' => 'Yes. We have installed in Kisumu, Vihiga, Voi, Machakos and beyond. Delivery and installation costs depend on distance.' ),
							array( 'q' => 'How do I pay?', 'a' => 'Once we confirm your order, pay by mobile money, bank transfer, card or cash, using your order or invoice number as the reference. You get an official receipt as soon as the payment is confirmed. For larger projects we take a deposit to start and the balance on handover.' ),
							array( 'q' => 'Are your technicians licensed?', 'a' => 'Yes. Our technicians and engineers are licensed by EPRA.' ),
						) ) ),
					),
				),
				'it-solutions' => self::it_page(),
				'training'     => self::training_page(),
				'careers'      => self::careers_page(),
			),
		);
	}

	public static function site() {
		$s = get_option( 'soko_site' );
		$d = self::default_site();
		if ( ! is_array( $s ) ) {
			return soko_abs( $d );
		}
		foreach ( $d as $k => $v ) {
			if ( ! isset( $s[ $k ] ) ) {
				$s[ $k ] = $v;
			}
		}
		return soko_abs( $s );
	}

	/** Draft preview from Site Studio, keyed by user. */
	public static function current() {
		if ( isset( $_GET['soko_preview'] ) && soko_can( 'soko_site' ) ) { // phpcs:ignore
			$d = get_transient( 'soko_site_draft_' . get_current_user_id() );
			if ( is_array( $d ) ) {
				return soko_abs( $d );
			}
		}
		return self::site();
	}

	private static function clean( $v, $key = '' ) {
		if ( is_array( $v ) ) {
			$o = array();
			foreach ( $v as $k => $x ) {
				$o[ $k ] = self::clean( $x, is_string( $k ) ? $k : $key );
			}
			return $o;
		}
		if ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) {
			return $v;
		}
		if ( 'text' === $key && false !== strpos( (string) $v, '<' ) ) {
			return wp_kses_post( $v );
		}
		if ( in_array( $key, array( 'html' ), true ) ) {
			return current_user_can( 'unfiltered_html' ) ? $v : wp_kses_post( $v );
		}
		return sanitize_textarea_field( (string) $v );
	}

	/** Keep the last ten published versions so a change can be undone. */
	public static function remember( $site, $note = '' ) {
		$h = get_option( 'soko_site_history', array() );
		$h = is_array( $h ) ? $h : array();
		$u = wp_get_current_user();
		array_unshift( $h, array( 'time' => soko_now(), 'user' => $u && $u->ID ? $u->display_name : '', 'note' => $note, 'site' => $site ) );
		update_option( 'soko_site_history', array_slice( $h, 0, 10 ), false );
	}

	public static function history() {
		$h = get_option( 'soko_site_history', array() );
		$out = array();
		foreach ( (array) $h as $i => $v ) {
			$out[] = array( 'i' => $i, 'time' => $v['time'], 'user' => $v['user'], 'note' => isset( $v['note'] ) ? $v['note'] : '' );
		}
		return $out;
	}

	public static function restore( $i ) {
		$h = get_option( 'soko_site_history', array() );
		if ( empty( $h[ $i ]['site'] ) ) {
			return new WP_Error( 'soko', 'That version is no longer available.', array( 'status' => 404 ) );
		}
		$ver = soko_rel( $h[ $i ]['site'] );
		$cur = get_option( 'soko_site' );
		self::remember( is_array( $cur ) ? $cur : soko_rel( self::site() ), 'restore of an earlier version' );
		update_option( 'soko_site', $ver, false );
		update_option( 'soko_site_ver', (string) microtime( true ), false );
		update_option( 'soko_flush', 1, false );
		return $ver;
	}

	public static function save( $data ) {
		if ( isset( $data['site'] ) && is_array( $data['site'] ) && isset( $data['site']['pages'] ) ) {
			$data = $data['site'];
		}
		$draft = ! empty( $data['_draft'] );
		$base  = isset( $data['_ver'] ) ? (string) $data['_ver'] : '';
		unset( $data['_draft'], $data['_ver'] );
		if ( ! $draft && $base && $base !== (string) get_option( 'soko_site_ver', '' ) ) {
			return new WP_Error( 'soko_conflict', 'Someone else published changes to the website while you were editing. Discard your changes to load theirs, then make your edits again.', array( 'status' => 409 ) );
		}
		$site = soko_rel( self::clean( $data ) );
		if ( $draft ) {
			set_transient( 'soko_site_draft_' . get_current_user_id(), $site, DAY_IN_SECONDS );
			return array( 'draft' => true );
		}
		$old = get_option( 'soko_site' );
		$old = is_array( $old ) ? $old : soko_rel( self::site() );
		$what = array();
		foreach ( (array) ( isset( $site['pages'] ) ? $site['pages'] : array() ) as $k => $pg ) {
			if ( ! isset( $old['pages'][ $k ] ) ) {
				$what[] = 'new page ' . ( isset( $pg['title'] ) ? $pg['title'] : $k );
			} elseif ( wp_json_encode( $old['pages'][ $k ] ) !== wp_json_encode( $pg ) ) {
				// Name the sections that changed, so versions can be told apart.
				$secs = array();
				$on   = isset( $pg['sections'] ) ? (array) $pg['sections'] : array();
				$oo   = isset( $old['pages'][ $k ]['sections'] ) ? (array) $old['pages'][ $k ]['sections'] : array();
				foreach ( $on as $si => $sec ) {
					if ( ! isset( $oo[ $si ] ) || wp_json_encode( $oo[ $si ] ) !== wp_json_encode( $sec ) ) {
						$lab = ! empty( $sec['title'] ) ? $sec['title'] : ( isset( $sec['type'] ) ? ucfirst( str_replace( '_', ' ', $sec['type'] ) ) : 'a section' );
						$secs[] = wp_strip_all_tags( $lab );
					}
				}
				if ( count( $oo ) > count( $on ) ) {
					$secs[] = 'a section removed';
				}
				$what[] = ( isset( $pg['title'] ) ? $pg['title'] : $k ) . ' page' . ( $secs ? ' (' . implode( ', ', array_slice( array_unique( $secs ), 0, 3 ) ) . ')' : '' );
			}
		}
		foreach ( array( 'header' => 'header and menu', 'footer' => 'footer' ) as $k => $lab ) {
			if ( isset( $site[ $k ] ) && wp_json_encode( isset( $old[ $k ] ) ? $old[ $k ] : null ) !== wp_json_encode( $site[ $k ] ) ) {
				$what[] = $lab;
			}
		}
		if ( ! $what && wp_json_encode( $old ) !== wp_json_encode( $site ) ) {
			$what[] = 'site settings';
		}
		if ( ! $what ) {
			return $site; // nothing changed, so no new version
		}
		self::remember( $old, 'changes to ' . implode( ', ', array_slice( $what, 0, 4 ) ) );
		update_option( 'soko_site', $site, false );
		update_option( 'soko_site_ver', (string) microtime( true ), false );
		delete_transient( 'soko_site_draft_' . get_current_user_id() );
		update_option( 'soko_flush', 1, false );
		$site['_ver'] = (string) get_option( 'soko_site_ver' );
		return $site;
	}

	/* ========================================================== rendering */

	public static function e( $s ) {
		return esc_html( (string) $s );
	}

	public static function link( $l ) {
		$l = (string) $l;
		if ( '' === $l ) {
			return '#';
		}
		if ( 0 === strpos( $l, '/' ) ) {
			return esc_url( home_url( $l ) );
		}
		return esc_url( $l );
	}

	public static function btn( $label, $link, $cls = 'b-sun' ) {
		return $label ? '<a class="btn ' . esc_attr( $cls ) . '" href="' . self::link( $link ) . '">' . self::e( $label ) . '</a>' : '';
	}

	public static function head( $p, $right = '' ) {
		if ( empty( $p['title'] ) && empty( $p['text'] ) ) {
			return '';
		}
		$kicks = array( 'categories' => 'Shop by need', 'products' => 'Best sellers', 'savings' => 'Savings calculator', 'services' => 'What we do', 'projects' => 'Our work', 'steps' => 'How it works', 'contact' => 'Talk to us', 'faq' => 'Good to know', 'testimonials' => 'Client stories', 'stats' => 'In numbers', 'features' => 'Why choose us', 'team' => 'Our people', 'gallery' => 'On site', 'columns' => 'Who we are', 'video' => 'Watch' );
		$type  = isset( $p['_type'] ) ? $p['_type'] : '';
		$kick  = isset( $p['kicker'] ) ? $p['kicker'] : ( isset( $kicks[ $type ] ) ? $kicks[ $type ] : '' );
		return '<div class="sec-head"><div>' . ( $kick ? '<span class="kick">' . self::e( $kick ) . '</span>' : '' ) . ( ! empty( $p['title'] ) ? '<h2>' . self::e( $p['title'] ) . '</h2>' : '' ) . ( ! empty( $p['text'] ) ? '<p>' . self::e( $p['text'] ) . '</p>' : '' ) . '</div>' . $right . '</div>';
	}

	public static function render( $s ) {
		$p = isset( $s['props'] ) ? (array) $s['props'] : array();
		$p['_type'] = isset( $s['type'] ) ? $s['type'] : '';
		$sid = isset( $s['id'] ) ? (string) $s['id'] : '';
		if ( 'training-live' === $sid && empty( $p['url'] ) ) {
			$p['url'] = (string) soko_setting( 'live_channel', '' );
			if ( '' === $p['url'] ) {
				return ''; // no channel yet, so no empty video box
			}
		}
		if ( ! empty( $p['items'] ) && is_array( $p['items'] ) ) {
			$p['items'] = array_values( array_filter( $p['items'], function ( $it ) { return empty( $it['needs'] ) || '' !== trim( (string) soko_setting( $it['needs'], '' ) ); } ) );
		}
		if ( 'training-alumni' === $sid && class_exists( 'Soko_Training' ) ) {
			$p['items'] = Soko_Training::quotes();
		}
		if ( 'training-hero' === $sid ) {
			$in = (array) soko_setting( 'training_intake', array() );
			if ( ! empty( $in['text'] ) && ( empty( $in['until'] ) || soko_today() <= $in['until'] ) ) {
				$p['kicker'] = ( ! empty( $p['kicker'] ) ? $p['kicker'] . ' · ' : '' ) . $in['text'];
			}
		}
		$m = 'r_' . $s['type'];
		if ( ! method_exists( __CLASS__, $m ) ) {
			return '';
		}
		return '<div class="sk-sec sk-' . esc_attr( $s['type'] ) . '" data-sec="' . esc_attr( $s['id'] ) . '">' . self::$m( $p ) . '</div>';
	}

	/** Illustrated scenes: a sunlit sky with one subject and energy flowing. */
	public static function scene( $kind, $id = 'a' ) {
		$id   = preg_replace( '/[^a-z0-9]/', '', $id . $kind );
		$defs = '<defs><linearGradient id="sk' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#cfe4ff"/><stop offset="1" stop-color="#f4f9ff"/></linearGradient><linearGradient id="pv' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2f6fd0"/><stop offset="1" stop-color="#123c84"/></linearGradient><pattern id="ce' . $id . '" width="16" height="12" patternUnits="userSpaceOnUse"><rect width="16" height="12" fill="url(#pv' . $id . ')"/><path d="M0 0H16M0 0V12" stroke="#9cc3ff" stroke-width=".8" opacity=".55"/></pattern></defs>';
		$night = 'light' === $kind;
		$sky   = $night ? '<rect width="1600" height="700" fill="#22396b"/><rect width="1600" height="700" fill="url(#sk' . $id . ')" opacity=".18"/>' : '<rect width="1600" height="700" fill="url(#sk' . $id . ')"/>';
		$sun   = $night ? '<g transform="translate(1240 130)"><circle r="46" fill="#fbe7b0"/><circle cx="18" cy="-10" r="44" fill="#22396b"/></g>' : '<g transform="translate(1180 140)"><circle r="120" fill="#ffd28a" opacity=".35"/><circle r="78" fill="#ffb347"/><circle r="62" fill="#f7941d"/></g>';
		$hills = $night
			? '<path d="M0 540 Q400 470 800 530 T1600 510 V700 H0z" fill="#1a3a2a"/><path d="M0 620 Q500 590 1000 620 T1600 610 V700 H0z" fill="#14301f"/>'
			: '<path d="M0 520 Q300 430 620 500 T1250 470 T1600 480 V700 H0z" fill="#b9dba0"/><path d="M0 580 Q400 520 800 575 T1600 560 V700 H0z" fill="#8fc46f"/><path d="M0 640 Q500 610 1000 640 T1600 630 V700 H0z" fill="#6aa94f"/>';
		$cells = 'url(#ce' . $id . ')';
		$flow  = function ( $d, $c = '#f7941d' ) {
			return '<path class="flow" d="' . $d . '" stroke="' . $c . '" stroke-width="6" fill="none" stroke-linecap="round"/>';
		};
		$s = '';
		switch ( $kind ) {
			case 'business':
				$rows = '';
				for ( $r = 0; $r < 3; $r++ ) {
					for ( $c = 0; $c < 9; $c++ ) {
						$x     = 40 + $r * 12 + $c * 64;
						$y     = 38 + $r * 14;
						$rows .= '<g transform="translate(' . $x . ' ' . $y . ') skewX(-30)"><rect width="58" height="12" fill="' . $cells . '" stroke="#0d2f6b" stroke-width="2"/></g>';
					}
				}
				$win = '';
				for ( $i = 0; $i < 5; $i++ ) {
					$win .= '<rect x="' . ( 40 + $i * 120 ) . '" y="140" width="80" height="60" rx="3" fill="#bcd6f7" stroke="#0f3474" stroke-width="4"/>';
				}
				$car = '';
				for ( $i = 0; $i < 4; $i++ ) {
					$car .= '<g transform="translate(' . ( 6 + $i * 70 ) . ' -34) skewX(-8)"><rect width="64" height="30" fill="' . $cells . '" stroke="#0d2f6b" stroke-width="2"/></g>';
				}
				$s = '<g transform="translate(760 330)"><rect x="0" y="80" width="640" height="220" fill="#eef2f8"/><rect x="0" y="80" width="640" height="26" fill="#1b4f9e"/><path d="M-10 84 L320 30 L650 84Z" fill="#c9d3e3"/>' . $rows . $win . '<rect x="270" y="215" width="100" height="85" fill="#0f3474"/></g><g transform="translate(420 520)"><rect x="0" y="0" width="300" height="10" fill="#0d2f6b"/>' . $car . '<rect x="20" y="10" width="8" height="90" fill="#7c8aa3"/><rect x="270" y="10" width="8" height="90" fill="#7c8aa3"/><rect x="60" y="60" width="120" height="44" rx="12" fill="#f7941d"/><circle cx="85" cy="104" r="12" fill="#0f1d36"/><circle cx="155" cy="104" r="12" fill="#0f1d36"/></g>' . $flow( 'M1120 210 C1080 260 1060 320 1080 370' );
				break;
			case 'farm':
				$crops = '';
				for ( $i = 0; $i < 7; $i++ ) {
					$crops .= '<path d="M' . ( 520 + $i * 60 ) . ' 640 q10 -40 22 -50 q8 20 -2 50z" fill="#3f8a32"/><path d="M' . ( 535 + $i * 60 ) . ' 640 q-14 -30 -24 -34 q2 20 14 34z" fill="#55a43f"/>';
				}
				$pan = '';
				for ( $i = 0; $i < 3; $i++ ) {
					$pan .= '<rect x="' . ( 30 + $i * 58 ) . '" y="-10" width="54" height="56" fill="' . $cells . '" stroke="#0d2f6b" stroke-width="2"/>';
				}
				$s = '<g transform="translate(1020 210)"><rect x="40" y="0" width="16" height="300" fill="#7c8aa3"/><rect x="140" y="0" width="16" height="300" fill="#7c8aa3"/><rect x="30" y="140" width="136" height="12" fill="#7c8aa3"/><ellipse cx="98" cy="-6" rx="88" ry="16" fill="#0f3474"/><rect x="10" y="-80" width="176" height="74" fill="#1b4f9e"/><ellipse cx="98" cy="-80" rx="88" ry="16" fill="#2f6fd0"/><path d="M10 -60h176M10 -40h176M10 -20h176" stroke="#0f3474" stroke-width="3"/></g><g transform="translate(700 420)"><rect x="70" y="40" width="10" height="120" fill="#7c8aa3"/><g transform="skewX(-20)">' . $pan . '</g><rect x="160" y="120" width="54" height="40" rx="6" fill="#f4f7fc" stroke="#0f3474" stroke-width="4"/><circle cx="187" cy="140" r="9" fill="#2fd27a"/></g>' . $crops . $flow( 'M915 520 C980 520 1040 480 1080 520', '#2f9bf0' ) . $flow( 'M1120 210 C1000 300 900 360 860 420' );
				break;
			case 'water':
				$s = '<g transform="translate(820 300)"><rect x="0" y="140" width="460" height="230" fill="#fff"/><rect x="0" y="140" width="40" height="230" fill="#e4ebf6"/><path d="M-30 150 L60 40 L400 40 L490 150Z" fill="#8a4424"/><g transform="translate(110 -10)"><rect x="0" y="0" width="230" height="40" rx="20" fill="#e9eef6" stroke="#0f3474" stroke-width="5"/><rect x="18" y="12" width="40" height="16" rx="8" fill="#f7941d"/></g><g transform="translate(100 46) skewX(-28)"><rect width="260" height="74" fill="' . $cells . '" stroke="#0d2f6b" stroke-width="3"/><path d="M65 0v74M130 0v74M195 0v74" stroke="#0d2f6b" stroke-width="3"/></g><rect x="70" y="200" width="90" height="80" rx="4" fill="#ffe2a8" stroke="#0f3474" stroke-width="5"/><rect x="300" y="200" width="90" height="80" rx="4" fill="#ffe2a8" stroke="#0f3474" stroke-width="5"/><rect x="190" y="260" width="76" height="110" rx="4" fill="#1b4f9e"/></g>' . $flow( 'M1120 210 C1100 250 1060 290 1030 330' ) . '<path class="flow" d="M960 470 q20 -20 0 -40 q-20 -20 0 -40" stroke="#ff7a59" stroke-width="5" fill="none" stroke-linecap="round"/>';
				break;
			case 'light':
				$poles = '';
				for ( $i = 0; $i < 4; $i++ ) {
					$x      = 700 + $i * 220;
					$poles .= '<path d="M' . ( $x - 60 ) . ' 560 L' . ( $x + 60 ) . ' 560 L' . ( $x + 10 ) . ' 330 L' . ( $x - 10 ) . ' 330Z" fill="#ffe7a3" opacity=".22"/><rect x="' . ( $x - 4 ) . '" y="250" width="8" height="330" fill="#9aa7bf"/><rect x="' . ( $x - 2 ) . '" y="250" width="70" height="8" fill="#9aa7bf"/><rect x="' . ( $x + 40 ) . '" y="240" width="56" height="16" rx="3" fill="' . $cells . '" stroke="#0d2f6b" stroke-width="2"/><rect x="' . ( $x + 38 ) . '" y="258" width="40" height="10" rx="4" fill="#fff4c9"/>';
				}
				$s = '<path d="M520 700 L1600 560 V700Z" fill="#2b3547"/>' . $poles;
				break;
			default:
				$panels = '';
				for ( $r = 0; $r < 2; $r++ ) {
					for ( $c = 0; $c < 6; $c++ ) {
						$y  = 28 + $r * 46;
						$x0 = 60 - $r * 14;
						$w  = 50 + $r * 2.4;
						$x  = $x0 + $c * ( $w + 4 );
						$panels .= '<polygon points="' . $x . ',' . $y . ' ' . ( $x + $w ) . ',' . $y . ' ' . ( $x + $w + 2 ) . ',' . ( $y + 40 ) . ' ' . ( $x - 6 ) . ',' . ( $y + 40 ) . '" fill="' . $cells . '" stroke="#0d2f6b" stroke-width="2"/>';
					}
				}
				$s = '<g transform="translate(860 300)"><rect x="0" y="120" width="420" height="230" fill="#fff"/><rect x="0" y="120" width="40" height="230" fill="#e4ebf6"/><path d="M-34 132 L40 14 L380 14 L454 132 Z" fill="#8a4424"/><path d="M-34 132 L40 14 L56 14 L-14 132Z" fill="#6b3218"/><path d="M-40 128 h500 v10 h-500z" fill="#5c2b14"/>' . $panels . '<rect x="60" y="180" width="80" height="70" rx="4" fill="#ffe2a8" stroke="#0f3474" stroke-width="5"/><rect x="280" y="180" width="80" height="70" rx="4" fill="#ffe2a8" stroke="#0f3474" stroke-width="5"/><rect x="175" y="240" width="70" height="110" rx="4" fill="#1b4f9e"/><circle cx="230" cy="298" r="5" fill="#f7941d"/><g transform="translate(450 250)"><rect width="70" height="100" rx="8" fill="#f4f7fc" stroke="#0f3474" stroke-width="4"/><rect x="14" y="16" width="42" height="20" rx="3" fill="#2fd27a"/><path d="M38 52l-10 16h10l-4 14 12-19h-10l3-11z" fill="#f7941d"/></g></g>' . $flow( 'M1110 220 C1080 260 1060 290 1040 318' ) . $flow( 'M1200 470 C1250 480 1290 520 1310 550' );
		}
		return '<svg class="scene" viewBox="0 0 1600 700" preserveAspectRatio="xMidYMax slice" aria-hidden="true">' . $defs . $sky . $sun . $hills . $s . '</svg>';
	}

	private static function r_hero_carousel( $p ) {
		$slides = isset( $p['slides'] ) ? (array) $p['slides'] : array();
		if ( ! $slides ) {
			return '';
		}
		$n = count( $slides );
		$h = '<section class="hero" aria-roledescription="carousel" data-autoplay="' . ( ! empty( $p['autoplay'] ) ? 1 : 0 ) . '"><div class="wrap hero-in"><div class="hstage">';
		foreach ( $slides as $i => $s ) {
			$img  = ! empty( $s['image'] ) ? ( $i ? '<img data-src="' . esc_url( $s['image'] ) . '" alt="" decoding="async">' : '<img src="' . esc_url( $s['image'] ) . '" alt="" fetchpriority="high">' ) : self::scene( isset( $s['scene'] ) ? $s['scene'] : 'home', 'h' . $i );
			$kick = ! empty( $s['kicker'] ) ? '<span class="kick">' . self::e( $s['kicker'] ) . '</span>' : '';
			$fact = ! empty( $s['fact'] ) ? '<div class="hfact"><b>' . self::e( $s['fact'] ) . '</b><span>' . self::e( isset( $s['fact_text'] ) ? $s['fact_text'] : '' ) . '</span></div>' : '';
			$h   .= '<div class="hslide' . ( 0 === $i ? ' on' : '' ) . '" role="group" aria-roledescription="slide" aria-label="' . ( $i + 1 ) . ' of ' . $n . '"' . ( $i ? ' aria-hidden="true"' : '' ) . '>';
			$h   .= '<div class="hcopy">' . $kick . ( 0 === $i ? '<h1>' : '<h2 class="h1">' ) . self::e( $s['title'] ) . ( 0 === $i ? '</h1>' : '</h2>' ) . '<p>' . self::e( $s['text'] ) . '</p><div class="row">' . self::btn( $s['cta_label'], $s['cta_link'] ) . self::btn( isset( $s['cta2_label'] ) ? $s['cta2_label'] : '', isset( $s['cta2_link'] ) ? $s['cta2_link'] : '', 'b-line' ) . '</div></div>';
			$h   .= '<div class="hpic">' . $img . $fact . '</div></div>';
		}
		$h .= '</div>';
		if ( $n > 1 ) {
			$h .= '<div class="htabs" role="tablist">';
			foreach ( $slides as $i => $s ) {
				$label = ! empty( $s['tab'] ) ? $s['tab'] : ( 'Slide ' . ( $i + 1 ) );
				$h    .= '<button role="tab" aria-selected="' . ( 0 === $i ? 'true' : 'false' ) . '"' . ( 0 === $i ? ' class="on"' : '' ) . '><span>0' . ( $i + 1 ) . '</span>' . self::e( $label ) . '<i></i></button>';
			}
			$h .= '</div>';
		}
		return $h . '</div></section>';
	}

	private static function r_page_hero( $p ) {
		$style = isset( $p['style'] ) ? $p['style'] : 'sky';
		$img   = ! empty( $p['image'] ) ? esc_url( $p['image'] ) : '';
		$btn   = self::btn( isset( $p['cta_label'] ) ? $p['cta_label'] : '', isset( $p['cta_link'] ) ? $p['cta_link'] : '' );
		$path  = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$pk    = array( 'services' => 'Our services', 'projects' => 'Our work', 'about' => 'About us', 'contact' => 'Contact us' );
		$kick  = ! empty( $p['kicker'] ) ? $p['kicker'] : ( isset( $pk[ $path ] ) ? $pk[ $path ] : '' );
		$copy  = ( $kick ? '<span class="kick">' . self::e( $kick ) . '</span>' : '' ) . '<h1>' . self::e( $p['title'] ) . '</h1>' . ( ! empty( $p['text'] ) ? '<p>' . self::e( $p['text'] ) . '</p>' : '' ) . ( $btn ? '<div class="row">' . $btn . '</div>' : '' );
		if ( 'split' === $style && $img ) {
			return '<section class="phero split"><div class="wrap"><div class="pcopy">' . $copy . '</div><div class="pimg"><img src="' . $img . '" alt=""></div></div></section>';
		}
		if ( 'photo' === $style && $img ) {
			return '<section class="phero photo" style="--img:url(' . $img . ')"><div class="wrap"><div class="pcopy">' . $copy . '</div></div></section>';
		}
		if ( 'mosaic' === $style ) {
			$site  = self::current();
			$pj    = (array) $site['projects'];
			$kw    = 0;
			foreach ( $pj as $x ) {
				if ( preg_match( '/([\d.]+)\s*kW/i', $x['size'], $mm ) ) {
					$kw += (float) $mm[1];
				}
			}
			$sect  = count( array_unique( wp_list_pluck( $pj, 'sector' ) ) );
			$tiles = '';
			foreach ( array_slice( $pj, 0, 3 ) as $k => $x ) {
				$tiles .= '<figure class="mz mz' . $k . '"><img src="' . esc_url( $x['img'] ) . '" alt="" ' . ( $k ? 'loading="lazy"' : '' ) . '><figcaption>' . self::e( $x['name'] ) . '</figcaption></figure>';
			}
			return '<section class="phero mosaic"><div class="wrap"><div class="pcopy">' . $copy . '<div class="mzstats"><div><b>' . count( $pj ) . '</b><span>featured projects</span></div><div><b>' . esc_html( rtrim( rtrim( number_format( $kw, 1 ), '0' ), '.' ) ) . ' kW</b><span>of solar in these projects</span></div><div><b>' . (int) $sect . '</b><span>sectors served</span></div></div></div><div class="mzgrid">' . $tiles . '</div></div></section>';
		}
		if ( 'actions' === $style ) {
			$st  = Soko_Settings::all();
			$wa  = 'https://wa.me/' . soko_phone( $st['whatsapp'] );
			$ico = function ( $d ) {
				return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
			};
			return '<section class="phero actions"><div class="wrap"><div class="pcopy">' . $copy . '</div><div class="qa">'
				. '<a href="tel:+' . esc_attr( soko_phone( $st['phone'] ) ) . '"><i>' . $ico( 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2' ) . '</i><b>Call us</b><span>' . self::e( $st['phone'] ) . '</span></a>'
				. '<a href="' . esc_url( $wa ) . '" target="_blank" rel="noopener" class="wa2"><i>' . $ico( 'M3 21l1.6-4.6A8.5 8.5 0 1 1 8 20z' ) . '</i><b>WhatsApp</b><span>Chat with an engineer</span></a>'
				. '<a href="mailto:' . esc_attr( $st['email'] ) . '"><i>' . $ico( 'M3 5h18v14H3zM3 7l9 6 9-6' ) . '</i><b>Email</b><span>' . self::e( $st['email'] ) . '</span></a>'
				. '<a href="#quote-form"><i>' . $ico( 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11' ) . '</i><b>Quote form</b><span>Reply with advice and a price</span></a>'
				. '</div></div></section>';
		}
		if ( 'network' === $style ) {
			return '<section class="phero network"><div class="wrap"><div class="pcopy">' . $copy . '</div><div class="netart" aria-hidden="true">' . self::network_art() . '</div></div></section>';
		}
		if ( 'figure' === $style ) {
			$trk = '';
			if ( ! empty( $p['track'] ) && is_array( $p['track'] ) ) {
				// A drawn programme track: each stage as a node on one line, ending at the certificate.
				$n   = count( $p['track'] );
				$trk = '<ol class="trk" style="--n:' . $n . '">';
				foreach ( array_values( $p['track'] ) as $k => $t ) {
					$trk .= '<li style="--i:' . $k . '"><span class="tn">' . soko_icon( isset( $t['icon'] ) ? $t['icon'] : 'tools', 26 ) . '</span><b>' . self::e( isset( $t['title'] ) ? $t['title'] : '' ) . '</b><small>' . self::e( isset( $t['text'] ) ? $t['text'] : '' ) . '</small></li>';
				}
				$trk .= '</ol>';
			}
			$fig = ! empty( $p['fact'] ) ? '<div class="bigfig' . ( $trk ? ' hastrack' : '' ) . '"><b>' . self::e( $p['fact'] ) . '</b>' . ( ! empty( $p['fact_text'] ) ? '<span>' . self::e( $p['fact_text'] ) . '</span>' : '' ) . $trk . '</div>' : '';
			return '<section class="phero figure"><div class="wrap"><div class="pcopy">' . $copy . '</div>' . ( $img ? '<div class="pimg"><img src="' . $img . '" alt="">' . $fig . '</div>' : $fig ) . '</div></section>';
		}
		$scene = ! empty( $p['scene'] ) && 'sky' === $style ? self::scene( $p['scene'], 'p' ) : '';
		return '<section class="phero ' . esc_attr( $style ) . ( $scene ? ' has-scene' : '' ) . '">' . $scene . '<div class="wrap"><div class="pcopy">' . $copy . '</div></div></section>';
	}

	private static function r_certs( $p ) {
		$items = array();
		foreach ( preg_split( '/\r?\n/', (string) soko_setting( 'certifications', '' ) ) as $cl ) {
			$cp = array_map( 'trim', explode( '|', $cl, 2 ) );
			if ( '' !== $cp[0] ) {
				$items[] = $cp;
			}
		}
		if ( ! $items ) {
			return '';
		}
		$h = '<section class="certs"><div class="wrap"><div class="cribbon" role="list" aria-label="' . self::e( isset( $p['title'] ) && $p['title'] ? $p['title'] : 'Certified management systems' ) . '">';
		foreach ( $items as $c ) {
			preg_match( '/(\d{4,5})(?::(\d{4}))?/', $c[0], $num );
			$n    = isset( $num[1] ) ? $num[1] : '';
			$yr   = '';
			$seal = '<svg class="seal" viewBox="0 0 100 100" aria-hidden="true"><g class="seal-r" fill="#d6af4a"><circle cx="93.0" cy="50.0" r="9.6"/><circle cx="90.4" cy="64.7" r="9.6"/><circle cx="82.9" cy="77.6" r="9.6"/><circle cx="71.5" cy="87.2" r="9.6"/><circle cx="57.5" cy="92.3" r="9.6"/><circle cx="42.5" cy="92.3" r="9.6"/><circle cx="28.5" cy="87.2" r="9.6"/><circle cx="17.1" cy="77.6" r="9.6"/><circle cx="9.6" cy="64.7" r="9.6"/><circle cx="7.0" cy="50.0" r="9.6"/><circle cx="9.6" cy="35.3" r="9.6"/><circle cx="17.1" cy="22.4" r="9.6"/><circle cx="28.5" cy="12.8" r="9.6"/><circle cx="42.5" cy="7.7" r="9.6"/><circle cx="57.5" cy="7.7" r="9.6"/><circle cx="71.5" cy="12.8" r="9.6"/><circle cx="82.9" cy="22.4" r="9.6"/><circle cx="90.4" cy="35.3" r="9.6"/><circle cx="50" cy="50" r="44"/></g><circle cx="50" cy="50" r="37" fill="#0f2554"/><circle cx="50" cy="50" r="32" fill="none" stroke="#d6af4a" stroke-width="1.4"/><text x="50" y="' . ( $yr ? 47 : 52 ) . '" text-anchor="middle" font-size="20" font-weight="800" fill="#fff">ISO</text><text x="50" y="' . ( $yr ? 63 : 70 ) . '" text-anchor="middle" font-size="' . ( strlen( $n ) > 4 ? 15 : 17 ) . '" font-weight="800" fill="#eecf80">' . self::e( $n ) . '</text>' . ( $yr ? '<text x="50" y="75" text-anchor="middle" font-size="10" fill="#c8d2e6">' . self::e( $yr ) . '</text>' : '' ) . '</svg>';
			$h   .= '<div class="cr-item" role="listitem">' . $seal . '<span><b>' . self::e( $c[0] ) . '</b>' . self::e( ucfirst( isset( $c[1] ) ? $c[1] : '' ) ) . '</span></div>';
		}
		$line = (string) soko_setting( 'cert_line', '' );
		return $h . '</div>' . ( $line ? '<p class="certs-l">' . self::e( $line ) . '</p>' : '' ) . '</div></section>';
	}

	private static function r_paycard( $p ) {
		$s   = Soko_Settings::all();
		$b   = (array) $s['bank'];
		$u   = (array) ( isset( $s['bank_usd'] ) ? $s['bank_usd'] : array() );
		$row = function ( $k, $v ) { return '' !== trim( (string) $v ) ? '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>' : ''; };
		$cards = '';
		if ( ! empty( $b['paybill'] ) ) {
			$cards .= '<div class="pcard"><h3>' . soko_icon( 'battery', 26 ) . 'M-Pesa</h3><dl>' . $row( 'Paybill', $b['paybill'] ) . $row( 'Account', ! empty( $b['paybill_account'] ) ? $b['paybill_account'] : 'Your invoice number' ) . '</dl><p class="tiny">On your phone: M-Pesa, Lipa na M-Pesa, Pay Bill.</p></div>';
		}
		foreach ( array( array( $b, 'KES account' ), array( $u, 'USD account' ) ) as $x ) {
			list( $a, $label ) = $x;
			if ( empty( $a['account'] ) ) {
				continue;
			}
			$cards .= '<div class="pcard"><h3>' . soko_icon( 'shield', 26 ) . esc_html( ( ! empty( $a['name'] ) ? $a['name'] . ' · ' : '' ) . $label ) . '</h3><dl>' . $row( 'Account name', $a['account_name'] ) . $row( 'Account number', $a['account'] ) . $row( 'Branch', $a['branch'] ) . $row( 'Bank code', isset( $a['bank_code'] ) ? $a['bank_code'] : '' ) . $row( 'Branch code', isset( $a['branch_code'] ) ? $a['branch_code'] : '' ) . $row( 'SWIFT', isset( $a['swift'] ) ? $a['swift'] : '' ) . '</dl></div>';
		}
		if ( ! $cards ) {
			return '';
		}
		return '<section class="band"><div class="wrap">' . self::head( $p ) . '<div class="paycards">' . $cards . '</div><p class="tiny">Cheques payable to ' . esc_html( $s['cheques_to'] ) . '. Cash: always ask for an official receipt.</p></div></section>';
	}

	private static function r_trust_strip( $p ) {
		$h = '<section class="strip"><div class="wrap">';
		foreach ( (array) ( isset( $p['items'] ) ? $p['items'] : array() ) as $i ) {
			$h .= '<div>' . soko_icon( isset( $i['icon'] ) ? $i['icon'] : 'shield', 34 ) . '<span><b>' . self::e( $i['title'] ) . '</b>' . self::e( $i['text'] ) . '</span></div>';
		}
		return $h . '</div></section>';
	}

	private static function r_categories( $p ) {
		$h = '<section class="band"><div class="wrap">' . self::head( $p, '<a class="btn b-line" href="' . esc_url( home_url( '/shop/' ) ) . '">View all products</a>' ) . '<div class="cats">';
		$count = array();
		foreach ( Soko_Ledger::products( array( 'visible' => 1 ) ) as $pr ) {
			$count[ $pr['cat'] ] = isset( $count[ $pr['cat'] ] ) ? $count[ $pr['cat'] ] + 1 : 1;
		}
		foreach ( soko_categories() as $c ) {
			if ( 'services' === $c['id'] ) {
				continue;
			}
			$n  = isset( $count[ $c['id'] ] ) ? $count[ $c['id'] ] : 0;
			if ( ! $n && ! empty( $c['desk_only'] ) ) {
				continue;
			}
			$h .= '<a class="cat" href="' . esc_url( home_url( '/shop/' . $c['id'] . '/' ) ) . '"><div class="cimg">' . ( ! empty( $c['image'] ) ? '<img src="' . esc_url( $c['image'] ) . '" alt="" loading="lazy">' : '' ) . soko_icon( $c['icon'], 24 ) . '</div><span>' . self::e( $c['name'] ) . ( $n ? '<small>' . $n . '</small>' : '' ) . '</span></a>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_planner( $p ) {
		return '<section class="planner band" id="planner"><div class="wrap pl-grid"><div><h2>' . self::e( $p['title'] ) . '</h2><p class="lead">' . self::e( $p['text'] ) . '</p><div class="apps" data-planner-apps></div></div><div class="result" data-planner-result aria-live="polite"></div></div></section>';
	}

	private static function r_products( $p ) {
		$limit = ! empty( $p['limit'] ) ? (int) $p['limit'] : 8;
		$all   = Soko_Ledger::products( array( 'visible' => 1 ) );
		$src   = isset( $p['source'] ) ? $p['source'] : 'featured';
		if ( 'featured' === $src ) {
			$all = array_filter( $all, function ( $x ) { return $x['featured']; } );
		} elseif ( 'offer' === $src ) {
			$all = array_filter( $all, function ( $x ) { return $x['was'] > $x['price']; } );
		} elseif ( 'category' === $src && ! empty( $p['category'] ) ) {
			$cat = $p['category'];
			$all = array_filter( $all, function ( $x ) use ( $cat ) { return $x['cat'] === $cat; } );
		} elseif ( 'new' === $src ) {
			usort( $all, function ( $a, $b ) { return $b['id'] - $a['id']; } );
		}
		$all = empty( $p['tabs'] ) ? array_slice( array_values( $all ), 0, $limit ) : array_values( $all );
		if ( ! $all ) {
			return '';
		}
		$tabs = '';
		if ( ! empty( $p['tabs'] ) ) {
			$site  = self::current();
			$every = Soko_Ledger::products( array( 'visible' => 1 ) );
			usort( $every, function ( $a, $b ) { return $b['featured'] - $a['featured']; } );
			$all   = $every;
			$tabs  = '<div class="ptabs" role="tablist" data-ptabs><button class="on" data-c="" role="tab">All</button>';
			foreach ( (array) $site['header']['menu'] as $m ) {
				if ( ! empty( $m['cats'] ) ) {
					$tabs .= '<button data-c="' . esc_attr( $m['cats'] ) . '"' . ( ! empty( $m['link'] ) ? ' data-href="' . self::link( $m['link'] ) . '"' : '' ) . ' role="tab">' . self::e( $m['label'] ) . '</button>';
				}
			}
			$tabs .= '</div>';
		}
		$h = '<section class="band"><div class="wrap">' . self::head( $p, '<a class="btn b-line" href="' . esc_url( home_url( '/shop/' . ( 'category' === $src && ! empty( $p['category'] ) ? $p['category'] . '/' : '' ) ) ) . '">Shop all</a>' ) . $tabs . '<div class="grid" data-limit="' . (int) $limit . '"' . ( $tabs ? ' data-tabgrid' : '' ) . '>';
		foreach ( $all as $k => $x ) {
			$c  = Soko_Store::card( $x );
			$c  = preg_replace( '/^<article class="card"/', '<article class="card" data-cat="' . esc_attr( $x['cat'] ) . '"' . ( $k >= $limit ? ' hidden' : '' ), $c );
			$h .= $c;
		}
		return $h . '</div></div></section>';
	}

	private static function r_services( $p ) {
		$n = count( (array) ( isset( $p['items'] ) ? $p['items'] : array() ) );
		$h = '<section class="band"><div class="wrap">' . self::head( $p ) . '<div class="svc' . ( ( 4 === $n || $n >= 7 ) && 0 !== $n % 3 ? ' c4' : '' ) . '">';
		foreach ( (array) ( isset( $p['items'] ) ? $p['items'] : array() ) as $i ) {
			$ico = isset( $i['icon'] ) ? $i['icon'] : 'panel';
			$img = ! empty( $i['image'] ) ? '<span class="simg"><img src="' . esc_url( $i['image'] ) . '" alt="" loading="lazy"></span>' : '<span class="simg art" aria-hidden="true"><i class="ag"></i>' . soko_icon( $ico, 64 ) . '</span>';
			$h  .= '<a class="has-img" href="' . self::link( isset( $i['link'] ) ? $i['link'] : '' ) . '">' . $img . '<span class="sbody">' . soko_icon( isset( $i['icon'] ) ? $i['icon'] : 'panel', 26 ) . '<h3>' . self::e( $i['title'] ) . '</h3><p>' . self::e( $i['text'] ) . '</p><em>' . self::e( ! empty( $i['cta'] ) ? $i['cta'] : 'Learn more' ) . ' <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14M13 6l6 6-6 6"/></svg></em></span></a>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_projects( $p ) {
		$site  = self::current();
		$items = (array) $site['projects'];
		$limit = isset( $p['limit'] ) ? (int) $p['limit'] : 4;
		if ( $limit ) {
			$items = array_slice( $items, 0, $limit );
		}
		$filters = '';
		if ( ! empty( $p['filters'] ) ) {
			$secs    = array_unique( wp_list_pluck( $items, 'sector' ) );
			$filters = '<div class="filters" data-pj-filters><button class="chip on" data-f="">All</button>';
			foreach ( $secs as $s ) {
				$filters .= '<button class="chip" data-f="' . esc_attr( $s ) . '">' . self::e( $s ) . '</button>';
			}
			$filters .= '</div>';
		}
		$right = $limit ? '<a class="btn b-line" href="' . esc_url( home_url( '/projects/' ) ) . '">All projects</a>' : '';
		$h     = '<section class="band tint"><div class="wrap">' . self::head( $p, $right ) . $filters . '<div class="proj">';
		foreach ( $items as $x ) {
			$h .= '<figure class="pj" data-sector="' . esc_attr( $x['sector'] ) . '" tabindex="0" role="button" aria-label="' . esc_attr( 'More about ' . $x['name'] ) . '" data-pj="' . esc_attr( wp_json_encode( array( 'name' => $x['name'], 'place' => $x['place'], 'size' => $x['size'], 'type' => $x['type'], 'sector' => $x['sector'], 'img' => $x['img'], 'details' => isset( $x['details'] ) ? $x['details'] : '' ) ) ) . '"><img src="' . esc_url( $x['img'] ) . '" alt="' . esc_attr( $x['name'] . ' solar installation' ) . '" loading="lazy"><figcaption><span class="size">' . self::e( $x['size'] ) . '</span><h3>' . self::e( $x['name'] ) . '</h3><p>' . self::e( $x['type'] ) . ' · ' . self::e( $x['place'] ) . '</p></figcaption></figure>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_steps( $p ) {
		$items = (array) ( isset( $p['items'] ) ? $p['items'] : array() );
		$h     = '<section class="band steps-band"><div class="wrap">' . self::head( $p ) . '<ol class="steps tl" style="--n:' . max( 1, count( $items ) ) . '"><span class="tl-line"><i></i></span>';
		foreach ( $items as $k => $i ) {
			$h .= '<li style="--i:' . (int) $k . '"><span class="dot">' . soko_icon( isset( $i['icon'] ) ? $i['icon'] : 'bulb', 30 ) . '<em>' . ( $k + 1 ) . '</em></span><h3>' . self::e( $i['title'] ) . '</h3><p>' . self::e( $i['text'] ) . '</p></li>';
		}
		return $h . '</ol></div></section>';
	}

	private static function r_logos( $p ) {
		$row = function ( $title, $items, $rev ) {
			if ( ! $items ) {
				return '';
			}
			$one = '';
			// Repeat a short list so one copy is wider than the row; the scroll then never shows a gap.
			while ( count( $items ) < 10 ) {
				$items = array_merge( $items, $items );
			}
			foreach ( $items as $i ) {
				$one .= ! empty( $i['logo'] ) ? '<span class="lg"><img src="' . esc_url( $i['logo'] ) . '" alt="' . esc_attr( $i['name'] ) . '"></span>' : '<span class="lg">' . self::e( $i['name'] ) . '</span>';
			}
			return '<div class="mq-row"><h3>' . self::e( $title ) . '</h3><div class="mq' . ( $rev ? ' rev' : '' ) . '"><div class="mq-track">' . $one . $one . '</div></div></div>';
		};
		return '<section class="band logos-band"><div class="wrap">' . $row( isset( $p['title'] ) ? $p['title'] : '', isset( $p['left'] ) ? (array) $p['left'] : array(), false ) . $row( isset( $p['title2'] ) ? $p['title2'] : '', isset( $p['right'] ) ? (array) $p['right'] : array(), true ) . '</div></section>';
	}

	private static function r_savings( $p ) {
		$cfg = array(
			'tariff'  => ! empty( $p['tariff'] ) ? (float) $p['tariff'] : 30,
			'kwCost'  => ! empty( $p['kw_cost'] ) ? (float) $p['kw_cost'] : 75000,
			'kwhCost' => ! empty( $p['kwh_cost'] ) ? (float) $p['kwh_cost'] : 28000,
		);
		$img = ! empty( $p['image'] ) ? '<img src="' . esc_url( $p['image'] ) . '" alt="" loading="lazy">' : '';
		return '<section class="band savings" data-savings="' . esc_attr( wp_json_encode( $cfg ) ) . '"><div class="wrap sv-grid"><div class="sv-in">' . self::head( $p )
			. '<div class="sv-mode" role="radiogroup" aria-label="Where will you use solar?"><button class="on" data-m="home" role="radio" aria-checked="true">Home</button><button data-m="biz" role="radio" aria-checked="false">Business or institution</button></div>'
			. '<label class="sv-lab" for="svBill">Your monthly electricity bill</label><div class="sv-bill"><b data-sv-bill>KES 8,000</b><span>a month</span></div>'
			. '<input type="range" id="svBill" min="2000" max="150000" step="500" value="8000" data-sv-range>'
			. '<div class="sv-ticks"><span>KES 2,000</span><span>KES 150,000</span></div>'
			. '<p class="fine">Estimates from typical Kenyan sun hours and tariffs. An engineer confirms the exact size and price on a site survey.</p></div>'
			. '<div class="sv-out"><div class="sv-pic">' . $img . '</div><div class="sv-card"><div class="sv-kpis"><div><small>Suggested system</small><b data-sv-size>3 kW</b><em data-sv-batt>5 kWh battery</em></div><div><small>You could save</small><b data-sv-save>KES 5,000</b><em>a month</em></div><div><small>Pays for itself in</small><b data-sv-pay>4 years</b><em>then the savings are yours</em></div></div>'
			. '<div class="sv-bars"><div><span>Bill today</span><i style="--w:100%"><b data-sv-now>KES 8,000</b></i></div><div><span>With solar</span><i class="g out" data-sv-barafter style="--w:40%"><b data-sv-after>KES 3,000</b></i></div></div>'
			. '<div class="row"><a class="btn b-sun" href="' . esc_url( home_url( '/shop/kits/' ) ) . '" data-sv-kit>See matching kits</a><a class="btn b-line" href="' . esc_url( home_url( '/planner/' ) ) . '">Size it appliance by appliance</a></div></div></div></div></section>';
	}

	private static function r_text_image( $p ) {
		$side = isset( $p['side'] ) && 'left' === $p['side'] ? ' left' : '';
		$imgs = '';
		if ( ! empty( $p['image'] ) ) {
			$imgs .= '<img src="' . esc_url( $p['image'] ) . '" alt="" loading="lazy">';
		}
		if ( ! empty( $p['image2'] ) ) {
			$imgs .= '<img src="' . esc_url( $p['image2'] ) . '" alt="" loading="lazy">';
		}
		if ( ! empty( $p['art'] ) && 'certificate' === $p['art'] ) {
			$imgs = self::certificate_art();
		} elseif ( ! empty( $p['art'] ) && in_array( $p['art'], array( 'security', 'cloud' ), true ) ) {
			$imgs = self::it_art( $p['art'] );
		}
		static $ti_n = 0;
		$ti_n++;
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$svc  = 'services' === $path;
		$kick = ! empty( $p['kicker'] ) ? $p['kicker'] : ( $svc ? 'Service focus' : 'Our story' );
		return '<section class="band"><div class="wrap ti' . $side . '"><div class="ttext sec-head"><div><span class="kick' . ( $svc ? ' numbered' : '' ) . '">' . ( $svc ? '<em class="tnum">' . sprintf( '%02d', $ti_n ) . '</em>' : '' ) . self::e( $kick ) . '</span><h2>' . self::e( $p['title'] ) . '</h2><div class="rich">' . wp_kses_post( wpautop( isset( $p['text'] ) ? $p['text'] : '' ) ) . '</div>' . ( ! empty( $p['cta_label'] ) ? '<div class="row">' . self::btn( $p['cta_label'], $p['cta_link'], 'b-blue' ) . '</div>' : '' ) . '</div></div><div class="timg' . ( ! empty( $p['image2'] ) ? ' two' : '' ) . ( ! empty( $p['art'] ) ? ' hasart' : '' ) . '">' . $imgs . '</div></div></section>';
	}

	private static function r_columns( $p ) {
		$items = (array) ( isset( $p['items'] ) ? $p['items'] : array() );
		$h     = '<section class="band"><div class="wrap">' . self::head( $p ) . '<div class="cols c' . max( 2, min( 4, count( $items ) ) ) . '">';
		foreach ( $items as $i ) {
			$h .= '<div' . ( ! empty( $i['icon'] ) ? ' class="hasi"' : '' ) . '>' . ( ! empty( $i['icon'] ) ? '<span class="ci">' . soko_icon( $i['icon'], 26 ) . '</span>' : '' ) . '<h3>' . self::e( $i['title'] ) . '</h3><p>' . self::e( $i['text'] ) . '</p></div>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_stats( $p ) {
		$items = (array) ( isset( $p['items'] ) ? $p['items'] : array() );
		if ( ! $items ) {
			return '';
		}
		$h = '<section class="stats"><div class="wrap">';
		foreach ( $items as $i ) {
			$h .= '<div><b>' . self::e( $i['value'] ) . '</b><span>' . self::e( $i['label'] ) . '</span></div>';
		}
		return $h . '</div></section>';
	}

	private static function r_gallery( $p ) {
		$h = '<section class="band"><div class="wrap">' . self::head( $p ) . '<div class="gal">';
		foreach ( (array) ( isset( $p['images'] ) ? $p['images'] : array() ) as $i ) {
			if ( empty( $i['image'] ) ) {
				continue;
			}
			$h .= '<figure><img src="' . esc_url( $i['image'] ) . '" alt="' . esc_attr( isset( $i['caption'] ) ? $i['caption'] : '' ) . '" loading="lazy">' . ( ! empty( $i['caption'] ) ? '<figcaption>' . self::e( $i['caption'] ) . '</figcaption>' : '' ) . '</figure>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_testimonials( $p ) {
		$items = array_filter( (array) ( isset( $p['items'] ) ? $p['items'] : array() ), function ( $i ) { return ! empty( $i['quote'] ); } );
		if ( ! $items ) {
			return '';
		}
		$h = '<section class="band tint"><div class="wrap">' . self::head( $p ) . '<div class="quotes">';
		foreach ( $items as $i ) {
			$h .= '<blockquote><p>' . self::e( $i['quote'] ) . '</p><footer><b>' . self::e( $i['name'] ) . '</b>' . ( ! empty( $i['role'] ) ? ' · ' . self::e( $i['role'] ) : '' ) . '</footer></blockquote>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_faq( $p ) {
		if ( empty( $p['title'] ) ) {
			$p['title'] = 'Common questions';
		}
		$h = '<section class="band"><div class="wrap narrow">' . self::head( $p ) . '<div class="faq">';
		foreach ( (array) ( isset( $p['items'] ) ? $p['items'] : array() ) as $i ) {
			$h .= '<details><summary>' . self::e( $i['q'] ) . '</summary><p>' . self::e( $i['a'] ) . '</p></details>';
		}
		return $h . '</div></div></section>';
	}

	private static function r_cta_band( $p ) {
		$img  = ! empty( $p['image'] ) ? $p['image'] : '';
		$form = ! empty( $p['callback'] ) ? '<form class="cb" data-lead-form data-source="Call-me-back request" novalidate><input class="hp" name="website" tabindex="-1" autocomplete="off"><div class="f"><input name="name" placeholder="Your name" autocomplete="name" required aria-label="Your name"></div><div class="f"><input name="phone" placeholder="Phone number" inputmode="tel" autocomplete="tel" required aria-label="Phone"></div><input type="hidden" name="interest" value="Call me back"><button class="btn b-sun" type="submit">Call me back</button><p class="formmsg" role="status"></p></form>' : '';
		return '<section class="cta band' . ( $img ? ' has-img' : '' ) . '"><div class="wrap"><div class="cta-copy hd"><span class="kick">' . self::e( ! empty( $p['kicker'] ) ? $p['kicker'] : 'Free consultation' ) . '</span><h2>' . self::e( $p['title'] ) . '</h2><p>' . self::e( $p['text'] ) . '</p>' . $form . '<div class="row">' . self::btn( $p['cta_label'], $p['cta_link'], $form ? 'b-line' : 'b-sun' ) . self::btn( isset( $p['cta2_label'] ) ? $p['cta2_label'] : '', isset( $p['cta2_link'] ) ? $p['cta2_link'] : '', 'b-line' ) . '</div></div>' . ( $img ? '<div class="cta-pic"><img src="' . esc_url( $img ) . '" alt="" loading="lazy"><span class="cta-badge"><b>' . self::e( ! empty( $p['badge'] ) ? $p['badge'] : 'EPRA' ) . '</b>' . self::e( ! empty( $p['badge_text'] ) ? $p['badge_text'] : 'licensed engineers' ) . '</span></div>' : '' ) . '</div></section>';
	}

	private static function r_contact( $p ) {
		$s   = Soko_Settings::all();
		$ico = function ( $d ) {
			return '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
		};
		$wa  = 'https://wa.me/' . soko_phone( $s['whatsapp'] );
		$map = ! empty( $p['map'] ) && false !== strpos( $p['map'], 'google.com/maps' ) ? '<iframe class="map" src="' . esc_url( $p['map'] ) . '" loading="lazy" title="Map"></iframe>' : '';
		return '<section class="band" id="quote"><div class="wrap contact">' . self::head( $p ) . '<div class="cinfo">'
			. '<div class="nexts"><h3>What happens next</h3><ol><li><b>We call you back</b><span>An engineer calls within working hours to understand what you want to power.</span></li><li><b>Site survey</b><span>We check your roof, wiring and usage, in person or by video call. The fee comes off your system price.</span></li><li><b>Fixed quote</b><span>You get an itemised quote with installation, valid for ' . (int) soko_setting( 'quote_valid', 3 ) . ' ' . ( 1 === (int) soko_setting( 'quote_valid', 3 ) ? 'day' : 'days' ) . '.</span></li></ol></div>'
			. '<div>' . $ico( 'M12 21s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12zM12 11.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5' ) . '<span><b>Address</b>' . self::e( $s['address'] ) . '</span></div>'
			. '<div>' . $ico( 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2' ) . '<span><b>Hours</b>' . self::e( $s['hours'] ) . '</span></div>' . $map
			. '</div>' . Soko_Store::quote_form() . '</div></section>';
	}

	/** A drawn certificate of completion, matching the PDF the Desk issues. */
	private static function certificate_art() {
		$site = self::current();
		$logo = ! empty( $site['brand']['logo'] ) ? $site['brand']['logo'] : SOKO_URL . 'assets/img/dss-logo.png';
		return '<div class="certart" role="img" aria-label="Certificate of completion"><span class="cfr"></span><div class="cin">' . ( $logo ? '<img src="' . esc_url( $logo ) . '" alt="">' : '' ) . '<small>Certificate of completion</small><span class="ct">This is to certify that</span><i class="cl nm"></i><span class="ct">has completed three months of</span><b>Hands-on technical training</b><i class="cl s"></i><div class="cf"><span><i></i>Director</span><em class="seal">' . soko_icon( 'shield', 26 ) . '</em><span><i></i>Date</span></div></div></div>';
	}

	/** Drawings for the IT page: a protected network with backup, and the Microsoft cloud. */
	private static function it_art( $kind ) {
		if ( 'security' === $kind ) {
			$svg = '<svg viewBox="0 0 400 300" role="presentation"><g class="ia-orbit"><circle cx="200" cy="150" r="112"/><circle cx="200" cy="150" r="78"/></g>'
				. '<path class="ia-shield" d="M200 92l46 18v36c0 30-20 52-46 62-26-10-46-32-46-62v-36z"/><rect class="ia-lock" x="184" y="140" width="32" height="26" rx="5"/><path class="ia-lockarc" d="M190 140v-8a10 10 0 0 1 20 0v8"/>'
				. '<g class="ia-node" style="--d:0"><rect x="52" y="60" width="54" height="36" rx="6"/><path d="M46 102h66"/></g>'
				. '<g class="ia-node" style="--d:1"><rect x="296" y="56" width="44" height="58" rx="6"/><path d="M304 72h28M304 84h28M304 96h18"/></g>'
				. '<g class="ia-node" style="--d:2"><rect x="58" y="200" width="30" height="50" rx="6"/><circle cx="73" cy="240" r="3"/></g>'
				. '<g class="ia-node" style="--d:3"><path d="M300 238a18 18 0 0 1 34-8 14 14 0 1 1 6 27h-38a12 12 0 0 1-2-19z"/><path d="M322 262v-18m-7 7l7-7 7 7"/></g>'
				. '<path class="ia-link" d="M106 82L160 118M296 86L244 116M88 222L158 178M300 246L238 180"/></svg>';
		} else {
			$svg = '<svg viewBox="0 0 400 300" role="presentation"><path class="ia-cloud" d="M120 170a52 52 0 0 1 96-40 42 42 0 1 1 22 82H128a38 38 0 0 1-8-42z"/>'
				. '<g class="ia-apps"><rect x="168" y="150" width="22" height="22" rx="4"/><rect x="196" y="150" width="22" height="22" rx="4"/><rect x="224" y="150" width="22" height="22" rx="4"/><rect x="182" y="178" width="22" height="22" rx="4"/><rect x="210" y="178" width="22" height="22" rx="4"/></g>'
				. '<g class="ia-node" style="--d:0"><rect x="40" y="226" width="60" height="40" rx="6"/><path d="M34 272h72"/></g>'
				. '<g class="ia-node" style="--d:1"><rect x="170" y="240" width="60" height="40" rx="6"/><path d="M164 286h72"/></g>'
				. '<g class="ia-node" style="--d:2"><rect x="306" y="232" width="30" height="48" rx="6"/><circle cx="321" cy="270" r="3"/></g>'
				. '<path class="ia-link" d="M90 224l44-28M200 238v-26M314 230l-38-30"/></svg>';
		}
		return '<div class="itart ' . esc_attr( $kind ) . '" aria-hidden="true"><i class="ag"></i>' . $svg . '</div>';
	}

	/** A quiet connected-network drawing: devices, cloud and a shield joined by moving links. */
	private static function network_art() {
		$n = array( array( 80, 70 ), array( 250, 40 ), array( 400, 90 ), array( 150, 190 ), array( 320, 210 ), array( 460, 220 ), array( 90, 300 ), array( 240, 320 ), array( 400, 320 ) );
		$e = array( array( 0, 1 ), array( 1, 2 ), array( 0, 3 ), array( 1, 3 ), array( 1, 4 ), array( 2, 4 ), array( 2, 5 ), array( 3, 4 ), array( 4, 5 ), array( 3, 6 ), array( 3, 7 ), array( 4, 7 ), array( 4, 8 ), array( 5, 8 ), array( 6, 7 ), array( 7, 8 ) );
		$o = '<svg viewBox="0 0 540 380" role="presentation">';
		foreach ( $e as $i => $x ) {
			$o .= '<line class="nl" style="--d:' . ( $i % 6 ) . '" x1="' . $n[ $x[0] ][0] . '" y1="' . $n[ $x[0] ][1] . '" x2="' . $n[ $x[1] ][0] . '" y2="' . $n[ $x[1] ][1] . '"/>';
		}
		foreach ( $n as $i => $p ) {
			$o .= '<circle class="nn' . ( 4 === $i ? ' hub' : '' ) . '" style="--d:' . $i . '" cx="' . $p[0] . '" cy="' . $p[1] . '" r="' . ( 4 === $i ? 30 : 16 ) . '"/>';
		}
		$o .= '<path class="ni nw" d="M308 210l12-8 12 8v8c0 9-5 15-12 18-7-3-12-9-12-18z"/><path class="ni nw" d="M314 216l4 4 8-8"/>';
		$o .= '<rect class="ni" x="70" y="62" width="20" height="14" rx="2"/><path class="ni" d="M66 80h28"/>';
		$o .= '<path class="ni" d="M240 44a8 8 0 0 1 15-3 6 6 0 1 1 3 11h-17a5 5 0 0 1-1-8z"/>';
		$o .= '<rect class="ni" x="392" y="82" width="16" height="16" rx="2"/><path class="ni" d="M395 86h10M395 90h10M395 94h6"/>';
		return $o . '</svg>';
	}

	/** Open roles from the Desk, each with Apply, and the application form with an optional CV. */
	private static function r_careers( $p ) {
		$roles = class_exists( 'Soko_Careers' ) ? Soko_Careers::roles( true ) : array();
		$cards = '';
		foreach ( $roles as $r ) {
			$needs = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $r['needs'] ) ) );
			$cards .= '<article class="jobcard"><div class="jc-top"><h3>' . esc_html( $r['title'] ) . '</h3><span class="jc-tags"><i>' . esc_html( $r['type'] ) . '</i>' . ( $r['location'] ? '<i>' . esc_html( $r['location'] ) . '</i>' : '' ) . '</span></div>'
				. ( $r['summary'] ? '<p>' . esc_html( $r['summary'] ) . '</p>' : '' )
				. ( $needs ? '<h4>What you need</h4><ul>' . implode( '', array_map( function ( $n ) { return '<li>' . esc_html( ltrim( $n, "-•* \t" ) ) . '</li>'; }, $needs ) ) . '</ul>' : '' )
				. '<div class="jc-foot">' . ( $r['closes'] ? '<small>Apply by ' . esc_html( date_i18n( 'j F Y', strtotime( $r['closes'] ) ) ) . '</small>' : '<small>Open until filled</small>' ) . '<a class="btn b-sun" href="#apply" data-apply-role="' . esc_attr( $r['title'] ) . '">Apply</a></div></article>';
		}
		$general = 'Any future technician role';
		$opts    = '<option value="">Choose…</option>';
		foreach ( $roles as $r ) {
			$opts .= '<option>' . esc_html( $r['title'] ) . '</option>';
		}
		$opts .= '<option>' . esc_html( $general ) . '</option>';
		$f  = function ( $id, $label, $input ) { return '<div class="f"><label for="' . esc_attr( $id ) . '">' . $label . '</label>' . $input . '</div>'; };
		$sel = function ( $id, $name, $list, $req = '' ) { $o = '<select id="' . $id . '" name="' . $name . '" ' . $req . '><option value="">Choose…</option>'; foreach ( $list as $x ) { $o .= '<option>' . esc_html( $x ) . '</option>'; } return $o . '</select>'; };
		$form = '<form class="panel qform careerform" id="apply" data-career-form enctype="multipart/form-data" novalidate><h3>Apply</h3>'
			. $f( 'cvRole', 'Role', '<select id="cvRole" name="role" required>' . $opts . '</select>' )
			. '<div class="f2">' . $f( 'cvName', 'Full name', '<input id="cvName" name="name" autocomplete="name" required>' ) . $f( 'cvPhone', 'Phone', '<input id="cvPhone" name="phone" inputmode="tel" autocomplete="tel" placeholder="07XX XXX XXX" required>' ) . '</div>'
			. '<div class="f2">' . $f( 'cvEmail', 'Email <span class="opt">(optional)</span>', '<input id="cvEmail" name="email" type="email" autocomplete="email">' ) . $f( 'cvLoc', 'Where you live', '<input id="cvLoc" name="location" placeholder="e.g. Utawala, Nairobi">' ) . '</div>'
			. '<div class="f2">' . $f( 'cvTr', 'Training or qualification', '<input id="cvTr" name="training" placeholder="e.g. Diploma in Electrical Engineering">' ) . $f( 'cvExp', 'Experience in solar or electrical work', $sel( 'cvExp', 'experience', array( 'None yet', 'Less than 1 year', '1 to 2 years', '3 to 5 years', 'More than 5 years' ) ) ) . '</div>'
			. $f( 'cvLic', 'EPRA solar licence', $sel( 'cvLic', 'licence', array( 'None', 'T1', 'T2', 'T3', 'Applying for one' ) ) )
			. $f( 'cvAbout', 'Tell us about your work <span class="opt">(optional)</span>', '<textarea id="cvAbout" name="about" placeholder="e.g. installations you have done, systems you know, why this role"></textarea>' )
			. '<div class="f"><label for="cvFile">CV <span class="opt">(PDF, Word or a photo, up to 5 MB)</span></label><label class="cvdrop"><input id="cvFile" type="file" name="cv" accept=".pdf,.doc,.docx,image/jpeg,image/png"><span data-cvname>Choose your CV</span></label></div>'
			. '<label class="tick"><input type="checkbox" name="adult" value="1" required> I am 18 or over</label>'
			. '<label class="tick"><input type="checkbox" name="consent" value="1" required> I agree to Dynamic Smart Systems keeping my details for this application.</label><p class="tiny">We use your details only for hiring. Applications that do not go ahead are deleted after 12 months.</p>'
			. '<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button class="btn b-sun" type="submit">Send application</button><p class="formmsg" role="status"></p></form>';
		$list = $cards ? '<div class="jobs">' . $cards . '</div>' : '<div class="panel jobs-empty">' . soko_icon( 'tools', 40 ) . '<p>' . self::e( ! empty( $p['empty'] ) ? $p['empty'] : 'No roles are open right now. Send your details and we will call you when one opens.' ) . '</p></div>';
		return '<section class="band" id="roles"><div class="wrap">' . self::head( $p ) . '<div class="careers">' . $list . $form . '</div></div></section>';
	}

	/** IT enquiry, transport request or training application: details beside a form that lands in the Desk. */
	private static function r_enquiry( $p ) {
		$form  = isset( $p['form'] ) && in_array( $p['form'], array( 'it', 'transport', 'training', 'partner' ), true ) ? $p['form'] : 'it';
		$s     = Soko_Settings::all();
		$f     = function ( $id, $label, $input ) { return '<div class="f"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>' . $input . '</div>'; };
		$in    = function ( $id, $name, $extra = '' ) { return '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" ' . $extra . '>'; };
		$k     = substr( md5( $form . wp_json_encode( $p ) ), 0, 5 );
		$who   = $f( 'e' . $k . 'n', 'Full name', $in( 'e' . $k . 'n', 'name', 'autocomplete="name" required' ) ) . $f( 'e' . $k . 'p', 'Phone', $in( 'e' . $k . 'p', 'phone', 'inputmode="tel" autocomplete="tel" placeholder="07XX XXX XXX" required' ) );
		$mail  = $f( 'e' . $k . 'e', 'Email (optional)', $in( 'e' . $k . 'e', 'email', 'type="email" autocomplete="email"' ) );
		if ( 'it' === $form ) {
			$svc = array( 'Cybersecurity (Sophos)', 'Cloud backup and data protection (Acronis)', 'Microsoft cloud solutions', 'IT consultancy and support', 'CCTV and security systems', 'Artificial intelligence', 'Virtual reality', 'IT hardware and infrastructure', 'Something else' );
			$o   = '<option value="">Choose…</option>';
			foreach ( $svc as $x ) {
				$o .= '<option>' . esc_html( $x ) . '</option>';
			}
			$body = '<h3>Tell us what you need</h3><div class="f2">' . $who . '</div><div class="f2">' . $f( 'e' . $k . 'c', 'Company or organisation', $in( 'e' . $k . 'c', 'company', 'autocomplete="organization"' ) ) . $mail . '</div>' . $f( 'e' . $k . 's', 'What do you need help with?', '<select id="e' . $k . 's" name="service" required>' . $o . '</select>' ) . $f( 'e' . $k . 'm', 'Tell us a little more (optional)', '<textarea id="e' . $k . 'm" name="message" placeholder="e.g. 25 staff, need backups and email security"></textarea>' );
			$btn  = 'Send enquiry';
			$thx  = 'We will call you to discuss your needs.';
		} elseif ( 'partner' === $form ) {
			$body = '<h3>Ask about the support line</h3><div class="f2">' . $who . '</div><div class="f2">' . $f( 'e' . $k . 'c', 'Company', $in( 'e' . $k . 'c', 'company', 'autocomplete="organization" required' ) ) . $mail . '</div>' . $f( 'e' . $k . 'v', 'Installations you do a month (about)', $in( 'e' . $k . 'v', 'volume', 'inputmode="numeric" placeholder="e.g. 20"' ) ) . $f( 'e' . $k . 'm', 'Anything else (optional)', '<textarea id="e' . $k . 'm" name="message"></textarea>' );
			$btn  = 'Send enquiry';
			$thx  = 'We will call you to explain how it works.';
		} elseif ( 'transport' === $form ) {
			$body = '<h3>Request transport</h3><div class="f2">' . $who . '</div><div class="f2">' . $f( 'e' . $k . 'c', 'Company (optional)', $in( 'e' . $k . 'c', 'company', 'autocomplete="organization"' ) ) . $mail . '</div><div class="f2">' . $f( 'e' . $k . 'f', 'Collect from', $in( 'e' . $k . 'f', 'from', 'placeholder="Town or area" required' ) ) . $f( 'e' . $k . 't', 'Deliver to', $in( 'e' . $k . 't', 'to', 'placeholder="Town or area" required' ) ) . '</div><div class="f2">' . $f( 'e' . $k . 'l', 'What is being carried', $in( 'e' . $k . 'l', 'load', 'placeholder="e.g. 20 panels and 4 batteries"' ) ) . $f( 'e' . $k . 'd', 'Preferred date', $in( 'e' . $k . 'd', 'when', 'type="date" min="' . esc_attr( gmdate( 'Y-m-d', strtotime( soko_today() . ' +1 day' ) ) ) . '"' ) ) . '</div>' . $f( 'e' . $k . 'm', 'Notes (optional)', '<textarea id="e' . $k . 'm" name="message"></textarea>' );
			$btn  = 'Request a quote';
			$thx  = 'We will call you with a transport quote.';
		} else {
			$body = '<h3>Apply for the training</h3><div class="f2">' . $who . '</div><div class="f2">' . $f( 'e' . $k . 'sc', 'School or college', $in( 'e' . $k . 'sc', 'school', 'required' ) ) . $f( 'e' . $k . 'co', 'Course', $in( 'e' . $k . 'co', 'course', 'placeholder="e.g. Electrical installation"' ) ) . '</div><div class="f2">' . $f( 'e' . $k . 'i', 'Interested in', '<select id="e' . $k . 'i" name="interest" required><option value="">Choose…</option><option>Solar</option><option>IT</option><option value="Both">Solar and IT</option></select>' ) . $f( 'e' . $k . 'w', 'When can you start?', $in( 'e' . $k . 'w', 'start', 'placeholder="e.g. January 2027"' ) ) . '</div>' . $mail
				. '<label class="tick"><input type="checkbox" name="adult" value="1" required> I am 18 or over</label>';
			$btn  = 'Send application';
			$thx  = 'We will contact you about the next intake.';
		}
		$privacy = 'training' === $form ? 'We use your details only for this application. Applications that do not go ahead are deleted after 12 months.' : 'We use your details only to reply to this request.';
		$form_html = '<form class="panel qform" id="' . esc_attr( $form ) . '-form" data-lead-form data-form="' . esc_attr( $form ) . '" data-thanks="' . esc_attr( $thx ) . '" novalidate>' . $body
			. '<label class="tick"><input type="checkbox" name="consent" value="1" required> I agree to be contacted about this ' . ( 'training' === $form ? 'application' : 'request' ) . '.</label><p class="tiny">' . esc_html( $privacy ) . '</p>'
			. '<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button class="btn b-sun" type="submit">' . esc_html( $btn ) . '</button><p class="formmsg" role="status"></p></form>';
		$pts = '';
		foreach ( (array) ( isset( $p['items'] ) ? $p['items'] : array() ) as $i ) {
			if ( ! empty( $i['title'] ) ) {
				$pts .= '<li><b>' . self::e( $i['title'] ) . '</b>' . ( ! empty( $i['text'] ) ? '<span>' . self::e( $i['text'] ) . '</span>' : '' ) . '</li>';
			}
		}
		$ico = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg>';
		$info = ( $pts ? '<div class="nexts"><h3>' . self::e( ! empty( $p['next_title'] ) ? $p['next_title'] : 'What happens next' ) . '</h3><ol>' . $pts . '</ol></div>' : '' )
			. '<a href="tel:+' . esc_attr( soko_phone( $s['phone'] ) ) . '">' . $ico . '<span><b>Prefer to call?</b>' . self::e( $s['phone'] ) . '</span></a>'
			. ( ! empty( $p['image'] ) ? '<div class="simg enq-art"><img src="' . esc_url( $p['image'] ) . '" alt="" loading="lazy"></div>' : '<div class="simg art enq-art" aria-hidden="true"><i class="ag"></i>' . soko_icon( array( 'it' => 'support', 'transport' => 'truck', 'training' => 'cap', 'partner' => 'support' )[ $form ], 64 ) . '</div>' );
		return '<section class="band" id="' . esc_attr( $form ) . '"><div class="wrap contact">' . self::head( $p ) . '<div class="cinfo">' . $info . '</div>' . $form_html . '</div></section>';
	}

	private static function r_video( $p ) {
		if ( empty( $p['url'] ) || ! preg_match( '~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $p['url'], $m ) ) {
			return '';
		}
		return '<section class="band"><div class="wrap">' . self::head( $p ) . '<div class="video"><iframe src="https://www.youtube-nocookie.com/embed/' . esc_attr( $m[1] ) . '" title="' . esc_attr( isset( $p['title'] ) ? $p['title'] : 'Video' ) . '" allowfullscreen loading="lazy"></iframe></div></div></section>';
	}

	private static function r_rich_text( $p ) {
		return '<section class="band"><div class="wrap' . ( empty( $p['left'] ) ? ' narrow' : ' rleft' ) . '">' . ( ! empty( $p['title'] ) ? '<h2>' . self::e( $p['title'] ) . '</h2>' : '' ) . '<div class="rich">' . wp_kses_post( wpautop( isset( $p['text'] ) ? $p['text'] : '' ) ) . '</div></div></section>';
	}
}
