<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantPage;
use App\Models\Tenant\TenantPageSection;
use App\Models\Tenant\TenantNavItem;
use App\Models\Tenant\TenantServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PageBuilderController extends Controller
{
    /**
     * Section content fields that are expected to be arrays. When the editor
     * sends these as JSON strings (from hidden inputs alongside JSON-textarea
     * UIs), we decode them before storing so renderers get real arrays back.
     */
    private const ARRAY_FIELDS = [
        'features', 'steps', 'plans', 'items', 'testimonials',
        'groups',
        // MARKER-MOVING-FAST: the Moving fast popup's choices
        'mf_picked', 'mf_vendors', 'mf_cats', 'mf_brands',
        'shop_names', 'logos', 'competitors', 'rows', 'stats', 'images',
        // Hero buttons list (Phase 2 field)
        'buttons',
        // services category filter (multi-select)
        'category_ids',
        // footer link columns + social links
        'link_columns', 'social_links',
    ];

    private const DEFAULTS = [
        // nav v2 fields (Phase 2)
        'nav'           => [
            // Logo
            'show_logo'       => true,
            'logo_variant'    => 'auto',     // auto (contrast) | light | dark
            'logo_alignment'  => 'left',     // left | center
            'logo_size'       => 'medium',   // small | medium | large | xl
            // Customer account
            'show_account'    => true,
            'show_search'     => true,       // MARKER-NAV-SEARCH-TOGGLE
            // MARKER-SHOP-LOCATIONS: the strip above the bar
            'strip_on'        => false,
            'strip_today'     => true,
            'strip_phone'     => true,
            'strip_addr'      => false,
            'strip_msg'       => '',
            'strip_url'       => '',
            'strip_layout'    => 'split',    // split | center
            'strip_msg_phone' => false,
            'strip_bg'        => '',
            'strip_text'      => '',
            // CTA
            'show_cta'        => true,
            'cta_label'       => 'Book Now',
            'cta_url'         => '/book',
            'cta_style'       => 'primary',  // primary | outline | ghost
            // Layout
            'layout'          => 'standard', // standard | centered | split
            'sticky'          => true,
            'height'          => 'normal',   // compact | normal | spacious
            // Background
            'bg_mode'         => 'solid',    // solid | transparent | blur
            'bg_color'        => 'inherit',
            'border_bottom'   => 'hairline', // none | hairline | shadow
            // Colors
            'text_color'      => '',
            'link_color'      => '',
            'active_link_style' => 'underline', // none | underline | dot | pill
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,

            // Legacy compat
            'bg_style'        => 'solid',
        ],
        // Phase 2 Hero fields (v2)
        // Legacy fields (eyebrow/headline/accent_words/subheading/bg_color/text_color/
        // text_align/cta_primary_*/cta_secondary_*/note/height) are preserved for
        // backward compat. New fields below extend the editor: background image
        // with overlay, multi-line headlines, vertical alignment, padding, max-width,
        // button list (replaces cta_primary/secondary when set), advanced fields.
        'hero'          => [
            'eyebrow'             => '',
            'headline'            => 'Your headline here',
            'accent_words'        => '',
            'subheading'          => 'A short description.',
            'note'                => '',
            // Buttons: array of {label, url, style: primary|outline|ghost|link}.
            // If empty, renderer falls back to cta_primary/secondary for legacy.
            'buttons'             => [],
            // Legacy CTAs (kept for v1 content; new edits use buttons[])
            'cta_primary_label'   => 'Book Now',
            'cta_primary_url'     => '/book',
            // Design series: motion + blur (image mode).
            'bg_parallax'         => '0',
            'bg_parallax_depth'   => 35,
            'bg_blur'             => 0,
            'cta_secondary_label' => '',
            'cta_secondary_url'   => '',
            // Layout
            'height'              => 'large',
            'text_align'          => 'left',
            'vertical_align'      => 'center',
            'content_max_width'   => 680,
            'padding_top'         => 'normal',
            'padding_bottom'      => 'normal',
            // typography
            'headline_size'       => 'auto',
            'subheading_size'     => 'medium',
            // Style
            'bg_mode'             => 'color', // color | image | gradient
            'bg_color'            => 'inherit',
            'bg_gradient_from'    => '#1a1a1a',
            'bg_gradient_to'      => '#0a0a0a',
            'bg_gradient_angle'   => 135,
            'bg_image_url'        => '',
            'bg_image_position'   => 'center',
            'bg_image_size'       => 'cover',
            'bg_overlay_opacity'  => 45,
            'bg_overlay_color'    => '#000000',
            'text_color'          => '#ffffff',
            'text_color_body'     => '',
            'accent_color'        => '',
            // Advanced
            'anchor_id'           => '',
            'custom_classes'      => '',
            'hide_on_mobile'      => false,
            'hide_on_desktop'     => false,
        ],
        // services v2 fields (Phase 2)
        'services'      => [
            // Content
            'eyebrow'         => '',
            'heading'         => 'Our services',
            'accent_words'    => '',
            'subheading'      => '',
            'empty_state_text'=> 'No services available yet.',
            // Category filter
            'category_ids'    => [],     // [] = show all categories; populated array = show only these
            'max_per_category'=> 0,      // 0 = no limit
            // Layout
            'columns'         => 3,
            'card_style'      => 'card', // card | list | minimal
            'show_category_headers' => true,
            'show_prices'     => true,
            'show_descriptions' => true,
            'show_addons'     => false,
            'text_align'      => 'left',
            'padding_top'     => 'normal',
            'padding_bottom'  => 'normal',
            // Style
            'bg_mode'         => 'none', // none | color | gradient
            'bg_color'        => 'inherit',
            'bg_gradient_from'=> '#ffffff',
            'bg_gradient_to'  => '#fafafa',
            'text_color'      => '',
            'text_color_body' => '',
            'accent_color'    => '',
            'card_bg'         => '',
            'card_border'     => '',
            'card_hover_effect' => 'lift', // none | lift | accent-border
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,
        ],
        // text_image v2 fields (Phase 2)
        'text_image'    => [
            'eyebrow'         => '',
            'heading'         => 'About us',
            'accent_words'    => '',
            'body'            => 'Tell visitors who you are and why they should choose you. Replace this with your story.',
            'image_url'       => '',
            'image_alt'       => '',
            'image_position'  => 'right',
            'image_ratio'     => 'equal',
            'image_aspect'    => '4/3',
            'image_radius'    => 'medium',
            'buttons'         => [],
            // Legacy
            'cta_label'       => '',
            'cta_url'         => '',
            // Layout
            'text_align'      => 'left',
            'padding_top'     => 'normal',
            'padding_bottom'  => 'normal',
            // Style
            'bg_mode'         => 'none',
            'bg_color'        => '',
            'bg_gradient_from'=> '',
            'bg_gradient_to'  => '',
            'text_color'      => '',
            'text_color_body' => '',
            'accent_color'    => '',
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,
        ],

        // cta_banner v2 fields (Phase 2)
        'cta_banner'    => [
            'eyebrow'         => '',
            'headline'        => 'Ready to book?',
            'accent_words'    => '',
            'subheading'      => '',
            'note'            => '',
            'buttons'         => [],
            // Legacy
            'cta_label'       => 'Book Now',
            'cta_url'         => '/book',
            // Design series: motion + blur (image mode).
            'bg_parallax'     => '0',
            'bg_parallax_depth' => 35,
            'bg_blur'         => 0,
            // Layout
            'text_align'      => 'center',
            'content_max_width' => 640,
            'padding_top'     => 'normal',
            'padding_bottom'  => 'normal',
            // Style
            'bg_mode'         => 'color',
            'bg_color'        => 'inherit',
            'bg_gradient_from'=> '#0a0a0a',
            'bg_gradient_to'  => '#1a1a1a',
            'bg_image_url'    => '',
            'bg_overlay_opacity' => 50,
            'bg_overlay_color' => '#000000',
            'text_color'      => '#ffffff',
            'text_color_body' => '',
            'accent_color'    => '',
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,
        ],
        // MARKER-FEATURES-ACCORDION
        'features_accordion' => [
            'eyebrow' => 'Everything in one place', 'heading' => 'One tool. The entire shop.', 'accent_words' => '',
            'subheading' => 'Booking, work orders, point of sale and your customer records share one login and one set of data.',
            'panels' => [
                ['title' => 'Online booking', 'heading' => 'Booking that turns into work', 'body' => 'Customers pick a service and a time on your own website. It lands on your calendar and becomes a work order, no re-typing.', 'visual' => 'flow', 'color' => '#2a2556', 'accent' => '#8f86e8', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
                ['title' => 'Work orders', 'heading' => 'Every job on one ticket', 'body' => 'Status, charges, parts and staff notes in one place for every job.', 'visual' => 'wo', 'color' => '#3a2416', 'accent' => '#e39a5c', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
                ['title' => 'Point of sale', 'heading' => 'A register that knows your stock', 'body' => 'Walk-in sales, quotes and returns. Stock updates the moment a sale is finished.', 'visual' => 'pos', 'color' => '#1f3b2b', 'accent' => '#BEF264', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
                ['title' => 'Customer records', 'heading' => 'Records that build themselves', 'body' => 'History, spend and notes from every booking and sale, without data entry.', 'visual' => 'cust', 'color' => '#3a1f22', 'accent' => '#ee7a5f', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
                ['title' => 'Win-back emails', 'heading' => 'Bring back the ones who drifted', 'body' => 'Spot customers who\'ve drifted away and bring them back with campaigns.', 'visual' => 'wb', 'color' => '#172647', 'accent' => '#A9CBE8', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
                ['title' => 'Your website', 'heading' => 'Your brand, your website', 'body' => 'A full website builder on your own domain. Customers see your name and colours, not ours.', 'visual' => 'site', 'color' => '#3d1414', 'accent' => '#F3E36B', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
                ['title' => 'Grows with you', 'heading' => 'Add the pieces when you need them', 'body' => 'Rentals, an online store, staff scheduling and more. Same login, same customers.', 'visual' => 'grow', 'color' => '#24301a', 'accent' => '#BEF264', 'link_label' => 'See it in the demo', 'link_url' => '/demo', 'image' => ''],
            ],
            'start_panel' => 3, 'autoplay' => true, 'autoplay_seconds' => 7, 'panel_height' => 'l',
           
            'accent_color' => '', 'anchor_id' => '', 'custom_classes' => '', 'hide_on_mobile' => false, 'hide_on_desktop' => false,
        ],
        'feature_tiles' => [
            'eyebrow' => '', 'heading' => 'Everything in one place', 'accent_words' => '', 'subheading' => '', 'tiles' => [],
            'footer_text' => '', 'footer_cta_label' => '', 'footer_cta_url' => '',
            'accent_color' => '', 'anchor_id' => '', 'custom_classes' => '', 'hide_on_mobile' => false, 'hide_on_desktop' => false,
        ],
        // starting content uses the shop's real, conservative numbers
        'roi' => [
            'eyebrow' => 'The return', 'heading' => 'Tools that pay for themselves', 'accent_words' => 'pay for themselves',
            'subheading' => 'Real results from our own shop, and a calculator for yours.',
            's1_big' => '$8 → $3,000+', 's1_label' => 'One email campaign to 7,000 active customers.', 's1_source' => 'Our own shop, Ground Control', 's1_note' => 'Below our typical result for a single send.',
            's2_big' => 'Regulars, back on their own', 's2_label' => 'Customers who have gone quiet are spotted and invited back automatically.', 's2_source' => 'Runs in the background', 's2_note' => '',
            's3_big' => '', 's3_label' => '', 's3_source' => '', 's3_note' => '',
            'calc_on' => true, 'calc_title' => 'Rentals that extend themselves', 'calc_intro' => '',
            'calc_fleet' => 30, 'calc_rate' => 100, 'calc_idle' => 50, 'calc_length' => 1, 'calc_takeup' => 40, 'calc_discount' => 50, 'calc_note' => '',
            'accent_color' => '', 'anchor_id' => '', 'custom_classes' => '', 'hide_on_mobile' => false, 'hide_on_desktop' => false,
        ],
        'scroll_words' => ['prefix' => 'One system for', 'words' => "booking\nservice\nretail\nrentals\nmarketing", 'mode' => 'spotlight', 'size' => 'l', 'align' => 'left',
                           'text_color' => '', 'accent_color' => '', 'anchor_id' => '', 'custom_classes' => '', 'hide_on_mobile' => false, 'hide_on_desktop' => false],
        'image_gallery' => ['images'=>[],'columns'=>3],
        // sliding image carousel.
        'image_carousel' => [
            // Content
            'heading'          => '',
            'subheading'       => '',
            'images'           => [],
            // Layout
            'slides_per_view'  => '1',
            'aspect_ratio'     => 'wide',
            'gap'              => 'normal',
            // Behavior
            'autoplay'         => '0',
            'autoplay_seconds' => 5,
            'loop'             => '1',
            'show_arrows'      => '1',
            'show_dots'        => '1',
            // Style
            'radius'           => 'default',
            'show_captions'    => false,
            'bg_mode'          => 'none',
            'bg_color'         => '',
            // Advanced
            'anchor_id'        => '',
            'custom_classes'   => '',
            'hide_on_mobile'   => false,
            'hide_on_desktop'  => false,
        ],
        // contact_form v2 fields (Phase 2)
        'contact_form'  => [
            // Content
            'eyebrow'         => '',
            'heading'         => 'Get in touch',
            'accent_words'    => '',
            'subheading'      => '',
            'note'            => '',
            'submit_label'    => 'Send message',
            'success_text'    => "Thanks! We'll be in touch soon.",
            'privacy_text'    => '',
            // Fields
            'show_phone'      => true,
            'show_message'    => true,
            'label_name'      => 'Name',
            'label_email'     => 'Email',
            'label_phone'     => 'Phone',
            'label_message'   => 'Message',
            'placeholder_message' => 'How can we help you?',
            'message_rows'    => 5,
            // Layout
            'form_width'      => 'medium',
            'text_align'      => 'center',
            'padding_top'     => 'normal',
            'padding_bottom'  => 'normal',
            // Style
            'bg_mode'         => 'none',
            'bg_color'        => 'inherit',
            'bg_gradient_from'=> '#ffffff',
            'bg_gradient_to'  => '#fafafa',
            'input_style'     => 'default',
            'input_radius'    => 'medium',
            'text_color'      => '',
            'text_color_body' => '',
            'accent_color'    => '',
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,
        ],
        'booking_embed'  => ['heading'=>'Book online'],
        // live fleet showcase with rates + browse CTA.
        'rentals_showcase' => ['eyebrow'=>'','heading'=>'Rent the good stuff','body'=>'','category_id'=>'','max_models'=>6,'show_rates'=>'1','show_deposit'=>'0','cta_label'=>'Check availability','cta_url'=>'/rentals','bg_color'=>'','bg_mode'=>'none','bg_gradient_from'=>'','bg_gradient_to'=>'','bg_gradient_angle'=>135,'text_color'=>'','text_color_body'=>'','accent_color'=>'','card_bg'=>'','card_border'=>'','anchor_id'=>'','custom_classes'=>'','hide_on_mobile'=>false,'hide_on_desktop'=>false],
        // tenant-composed rental pages: single-model
        // spotlight, checkbox+drag category grid, embeddable live browse.
        'rental_spotlight'  => ['eyebrow'=>'','heading'=>'','body'=>'','model_id'=>'','image_url'=>'','image_alt'=>'','show_rates'=>'1','show_deposit'=>'0','cta_label'=>'Reserve','cta_url'=>'','bg_color'=>'','image_position'=>'left','image_radius'=>14,'bg_mode'=>'none','bg_gradient_from'=>'','bg_gradient_to'=>'','bg_gradient_angle'=>135,'text_color'=>'','text_color_body'=>'','accent_color'=>'','card_bg'=>'','card_border'=>'','anchor_id'=>'','custom_classes'=>'','hide_on_mobile'=>false,'hide_on_desktop'=>false],
        'rental_categories' => ['eyebrow'=>'','heading'=>'Rent by category','body'=>'','category_ids'=>'[]','category_images'=>'{}','show_counts'=>'1','bg_color'=>'','columns'=>'auto','tile_style'=>'photo','bg_mode'=>'none','bg_gradient_from'=>'','bg_gradient_to'=>'','bg_gradient_angle'=>135,'text_color'=>'','text_color_body'=>'','accent_color'=>'','card_bg'=>'','card_border'=>'','anchor_id'=>'','custom_classes'=>'','hide_on_mobile'=>false,'hide_on_desktop'=>false],
        'rental_browse'     => ['eyebrow'=>'','heading'=>'Check availability','body'=>'','show_deposit'=>'0','bg_color'=>'','button_bg'=>'','button_text'=>'','bg_mode'=>'none','bg_gradient_from'=>'','bg_gradient_to'=>'','bg_gradient_angle'=>135,'text_color'=>'','text_color_body'=>'','accent_color'=>'','card_bg'=>'','card_border'=>'','anchor_id'=>'','custom_classes'=>'','hide_on_mobile'=>false,'hide_on_desktop'=>false],
        // online store product showcase
        // MARKER-MOVING-FAST: items selling fastest at the shop's vendors (App\Support\MovingFast)
        'market_movers' => ['eyebrow'=>'Moving now','heading'=>'What customers are buying','body'=>'The items flying off the shelves this month. In stock with us or ordered in for you in a few days.','btn_label'=>'Shop everything','btn_url'=>'/shop','bg_color'=>'',
            'mf_list'=>'fast','mf_mode'=>'auto','mf_count'=>'8','mf_layout'=>'grid','mf_carry'=>'all','mf_vendors'=>[],'mf_cats'=>[],'mf_brands'=>[],'mf_min'=>'','mf_max'=>'','mf_picked'=>[],'mf_badges'=>'1','mf_prices'=>'1','mf_special'=>'show'],
        'products_showcase' => ['eyebrow'=>'','heading'=>'From the shop','body'=>'','category_id'=>'','max_items'=>8,'in_stock_only'=>'0','show_prices'=>'1','show_search'=>'0','search_placeholder'=>'','cta_label'=>'Browse the shop','cta_url'=>'/shop','bg_color'=>''],
        'classes_embed'  => ['heading'=>'Upcoming classes','show_filters'=>true,'weeks_ahead'=>2],
        // MARKER-POSTS
        'post_feed'      => ['eyebrow'=>'','heading'=>'Latest updates','body'=>'','feed'=>'','max_posts'=>3,'layout'=>'list','show_dates'=>'1','show_images'=>'1','empty_text'=>'Nothing posted yet — check back soon.','cta_label'=>'See all','cta_url'=>'','text_align'=>'left','bg_color'=>'','text_color'=>'','anchor_id'=>'','custom_classes'=>'','hide_on_mobile'=>false,'hide_on_desktop'=>false],
        'roadmap_grid'  => ['intro_text'=>'An honest look at where Intake is heading. Plans change as we learn from shops using the product.'],
        'changelog_list'=> ['intro_text'=>'Everything we shipped lately, reverse-chronological.'],
        // footer v2 fields (Phase 2)
        'footer'        => [
            // Brand
            'show_logo'       => true,
            'logo_size'       => 'medium',  // small | medium | large | xl
            'tagline_override'=> '',
            // Repeatable lists
            'link_columns'    => [],
            'social_links'    => [],
            // Contact info toggles
            'show_phone'      => false,
            'show_email'      => true,
            'show_address'    => false,
            'show_hours'      => false,
            'contact_source'  => 'loc',     // MARKER-SHOP-LOCATIONS: loc (Settings > Locations) | typed
            // inline contact form
            'show_form'       => false,
            'form_heading'    => 'Get in touch',
            'form_description'=> '',
            'form_button_label' => 'Send',
            'form_success_text' => "Thanks! We'll be in touch soon.",
            // contact-form phone field control
            'form_show_phone'   => true,
            'form_require_phone'=> false,
            // Copyright
            'copyright_text'  => '',
            'show_powered_by' => true,
            // Layout
            'layout'          => 'columns',      // columns | centered | minimal
            'text_align'      => 'left',
            'padding_top'     => 'normal',
            'padding_bottom'  => 'normal',
            // Style
            'bg_mode'         => 'color',
            'bg_color'        => 'inherit',
            'bg_gradient_from'=> '#0a0a0a',
            'bg_gradient_to'  => '#1a1a1a',
            'border_top'      => 'none',
            'text_color'      => '',
            'link_color'      => '',
            'muted_color'     => '',
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,

            // Legacy compat
            'show_copyright'  => true,
        ],

        // pricing_table v2 fields (Phase 2)
        'pricing_table' => [
            // Content
            'eyebrow'          => '',
            'heading'          => 'Simple, honest pricing',
            'accent_words'     => '',
            'subheading'       => '',
            'footnote'         => '',
            'plans'            => [
                ['eyebrow'=>'01 · BASIC','title'=>'Standard','price'=>'$90','price_suffix'=>'& up','badge_label'=>'','featured'=>false,'features'=>['Feature one','Feature two','Feature three'],'cta_label'=>'','cta_url'=>''],
                ['eyebrow'=>'02 · POPULAR','title'=>'Advanced','price'=>'$140','price_suffix'=>'& up','badge_label'=>'MOST BOOKED','featured'=>true,'features'=>['Everything in Standard','Feature four','Feature five'],'cta_label'=>'','cta_url'=>''],
                ['eyebrow'=>'03 · PREMIUM','title'=>'Premium','price'=>'$295','price_suffix'=>'& up','badge_label'=>'','featured'=>false,'features'=>['Everything in Advanced','Feature six','Feature seven'],'cta_label'=>'','cta_url'=>''],
            ],
            // Layout
            'columns'          => 'auto',     // auto | 2 | 3 | 4
            'featured_style'   => 'border',   // border | elevated | scale
            'feature_divider'  => 'dashed',   // none | solid | dashed
            'text_align'       => 'center',
            'padding_top'      => 'normal',
            'padding_bottom'   => 'normal',
            // Style
            'bg_mode'          => 'none',
            'bg_color'         => 'inherit',
            'bg_gradient_from' => '#0a0f1a',
            'bg_gradient_to'   => '#0f1828',
            'card_bg'          => '',
            'card_border'      => '',
            'text_color'       => '',
            'text_color_body'  => '',
            'accent_color'     => '',
            // Advanced
            'anchor_id'        => '',
            'custom_classes'   => '',
            'hide_on_mobile'   => false,
            'hide_on_desktop'  => false,
        ],
        // feature_grid v2 fields (Phase 2)
        'feature_grid' => [
            // Content
            'eyebrow'          => '',
            'heading'          => 'Why choose us',
            'accent_words'     => '',
            'subheading'       => '',
            'features'         => [
                ['icon'=>'','title'=>'Standard service','price'=>'$50 & up','body'=>'A short description of what is included.','cta_label'=>'','cta_url'=>''],
                ['icon'=>'','title'=>'Premium service','price'=>'$120 & up','body'=>'What makes this one worth the upgrade.','cta_label'=>'','cta_url'=>''],
                ['icon'=>'','title'=>'Custom work','price'=>'Ask for a quote','body'=>'Something out of the ordinary? Tell us what you need.','cta_label'=>'','cta_url'=>''],
            ],
            // Layout
            'layout'           => 'grid',     // grid | intro_split
            'columns'          => 3,
            'card_style'       => 'card',     // card | minimal
            'show_icons'       => true,
            'text_align'       => 'center',
            'padding_top'      => 'normal',
            'padding_bottom'   => 'normal',
            // Style
            'bg_mode'          => 'none',
            'bg_color'         => 'inherit',
            'bg_gradient_from' => '#0a0f1a',
            'bg_gradient_to'   => '#0f1828',
            'card_bg'          => '',
            'card_border'      => '',
            'text_color'       => '',
            'text_color_body'  => '',
            'accent_color'     => '',
            // Advanced
            'anchor_id'        => '',
            'custom_classes'   => '',
            'hide_on_mobile'   => false,
            'hide_on_desktop'  => false,
        ],
        // MARKER-SCREEN-GUIDE: help guides drawn on one screenshot (edited in HelpGuideEditor)
        'screen_guide' => [
            'image_url' => '',
            'image_w'   => 0,
            'image_h'   => 0,
            'intro'     => '',
            'steps'     => [],
        ],
        // step_timeline v2 fields (Phase 2)
        'step_timeline' => [
            // Content
            'eyebrow'          => '',
            'heading'          => 'How it works',
            'accent_words'     => '',
            'subheading'       => '',
            'steps' => [
                ['title' => 'Book',     'desc' => 'Pick a time online or give us a call.',      'icon' => ''],
                ['title' => 'Check in', 'desc' => 'Tell us what you need and we confirm the details.', 'icon' => ''],
                ['title' => 'Service',  'desc' => 'Our team gets the work done.',              'icon' => ''],
                ['title' => 'Done',     'desc' => 'We let you know the moment it is ready.',   'icon' => ''],
            ],
            // Layout
            'layout'           => 'horizontal',  // horizontal | vertical | cards
            'connector'        => 'line',        // line | dots | arrow | none
            'show_numbers'     => true,
            'number_style'     => 'circle',      // circle | square | underline
            'text_align'       => 'center',
            'padding_top'      => 'normal',
            'padding_bottom'   => 'normal',
            // Style
            'bg_mode'          => 'none',
            'bg_color'         => 'inherit',
            'bg_gradient_from' => '#ffffff',
            'bg_gradient_to'   => '#fafafa',
            'text_color'       => '',
            'text_color_body'  => '',
            'accent_color'     => '',
            // Advanced
            'anchor_id'        => '',
            'custom_classes'   => '',
            'hide_on_mobile'   => false,
            'hide_on_desktop'  => false,
        ],
        'testimonial_carousel' => [
            'eyebrow' => '', 'heading' => 'What customers say', 'subheading' => '',
            'testimonials' => [['quote' => 'This changed how we run the shop.', 'author' => 'Name', 'role' => 'Owner']],
        ],
        // logo_bar v2 fields (Phase 2)
        'logo_bar'         => [
            // Content
            'eyebrow'          => '',
            'heading'          => 'Trusted by',
            'accent_words'     => '',
            'subheading'       => '',
            'logos'            => [],
            // Layout
            'layout'           => 'grid',          // grid | marquee
            'cols'             => 'auto',          // auto | 3 | 4 | 5 | 6
            'logo_size'        => 'medium',        // small | medium | large
            'marquee_speed'    => 'normal',        // slow | normal | fast
            'text_align'       => 'center',
            'padding_top'      => 'compact',
            'padding_bottom'   => 'compact',
            // Style
            'bg_mode'          => 'none',
            'bg_color'         => 'inherit',
            'bg_gradient_from' => '#ffffff',
            'bg_gradient_to'   => '#fafafa',
            'logo_treatment'   => 'grayscale_hover', // color | grayscale | grayscale_hover | muted
            'text_color'       => '',
            'text_color_body'  => '',
            'accent_color'     => '',
            // Advanced
            'anchor_id'        => '',
            'custom_classes'   => '',
            'hide_on_mobile'   => false,
            'hide_on_desktop'  => false,

            // Legacy compat (v1 parallel array)
            'shop_names'       => [],
        ],
        // faq_accordion v2 fields (Phase 2)
        'faq_accordion'    => [
            // Content
            'eyebrow'          => '',
            'heading'          => 'Frequently asked',
            'accent_words'     => '',
            'subheading'       => '',
            'items'            => [
                ['question'=>'A common question?','answer'=>'A clear answer.','open_default'=>false],
            ],
            // Layout
            'open_mode'        => 'multiple',     // multiple | single
            'style'            => 'divider',      // bordered | divider | minimal
            'width'            => 'medium',
            'icon_style'       => 'chevron',      // chevron | plus | arrow | none
            'text_align'       => 'center',
            'padding_top'      => 'normal',
            'padding_bottom'   => 'normal',
            // Style
            'bg_mode'          => 'none',
            'bg_color'         => 'inherit',
            'bg_gradient_from' => '#ffffff',
            'bg_gradient_to'   => '#fafafa',
            'text_color'       => '',
            'text_color_body'  => '',
            'accent_color'     => '',
            // Advanced
            'anchor_id'        => '',
            'custom_classes'   => '',
            'hide_on_mobile'   => false,
            'hide_on_desktop'  => false,
        ],
        'comparison_table' => ['eyebrow'=>'','heading'=>'How we compare','subheading'=>'','competitors'=>['Intake','Other'],'rows'=>[['feature'=>'Feature','values'=>['yes','no']]]],
        'industry_pack_showcase' => ['eyebrow'=>'','heading'=>'Built for your industry','subheading'=>'Pick your industry, get pre-configured services, pricing, and content.','limit'=>12,'show_all_link'=>true],
        // marketing-only; heading/subheading blank = the booking type's own name/description
        'book_call' => ['eyebrow'=>'Book a call','heading'=>'','subheading'=>'','booking_type'=>'demo','layout'=>'calendar','button_label'=>'Book a call','slot_count'=>5,'show_host'=>1],
        // marketing-only; the reset/no-send line is fixed copy
        'try_demo' => ['eyebrow'=>'See it working','heading'=>'','subheading'=>'','demo_slug'=>'demo','layout'=>'card','button_label'=>'Try the demo'],
        // stats_row v2 fields (Phase 2)
        'stats_row'        => [
            // Content
            'eyebrow'         => '',
            'heading'         => 'By the numbers',
            'accent_words'    => '',
            'subheading'      => '',
            'stats'           => [
                ['number'=>'200+','label'=>'Businesses','description'=>''],
                ['number'=>'50k+','label'=>'Appointments','description'=>''],
                ['number'=>'24','label'=>'Industries','description'=>''],
            ],
            // Layout
            'columns'         => 'auto',
            'number_size'     => 'large',
            'stats_align'     => 'center',
            'text_align'      => 'center',
            'divider'         => 'none',
            'padding_top'     => 'normal',
            'padding_bottom'  => 'normal',
            // Style
            'bg_mode'         => 'none',
            'bg_color'        => 'inherit',
            'bg_gradient_from'=> '#ffffff',
            'bg_gradient_to'  => '#fafafa',
            'text_color'      => '',
            'text_color_body' => '',
            'accent_color'    => '',
            // Advanced
            'anchor_id'       => '',
            'custom_classes'  => '',
            'hide_on_mobile'  => false,
            'hide_on_desktop' => false,
        ],
        'screen_showcase'  => ['eyebrow'=>'','step_num'=>1,'heading'=>'Step heading','body'=>'Short body for this step.','points'=>[],'desktop_label'=>'Desktop','desktop_lines'=>[],'mobile_label'=>'Mobile','mobile_lines'=>[],'mobile_note'=>'','flip'=>false],
        'legal_doc'        => ['doc_title'=>'Document title','effective_date'=>'','updated_date'=>'','intro_paragraph'=>'','show_toc'=>true,'sections'=>[['heading'=>'Section heading','blocks'=>[['type'=>'paragraph','text'=>'']]]]],
        // raw HTML block, rendered as-is on the public page.
        'custom_html'      => ['html'=>'', 'bg_color'=>'', 'padding_y'=>'normal', 'fit_width'=>'1'], // new blocks sit inside the page width
        // feature groups with an index (marketing pages).
        // (The custom_html default was listed twice; the duplicate is gone.)
        'feature_groups'   => ['eyebrow'=>'','heading'=>'','subheading'=>'','anchor_id'=>'','groups'=>[
            ['label'=>'Booking','heading'=>'Bookings that fit the shop.','lead'=>'','features'=>[['title'=>'Your booking page','body'=>'On your own domain.']]],
            ['label'=>'Register','heading'=>'A register that knows the job.','lead'=>'','features'=>[['title'=>'Card, cash and payment links','body'=>'At the counter or by link.']]],
        ]],
    ];

    public function index(Request $request)
    {
        $tenant = tenant();

        if ($request->has('edit')) {
            return $this->editPage($tenant, $request->input('edit'));
        }

        $pages = TenantPage::where('tenant_id', $tenant->id)
            ->orderByDesc('is_home')->orderBy('nav_order')->get();

        if ($pages->isEmpty()) {
            $home = TenantPage::create([
                'tenant_id' => $tenant->id, 'title' => 'Home', 'slug' => 'home',
                'is_home' => true, 'is_published' => false, 'is_in_nav' => false, 'nav_order' => 0,
            ]);
            $this->seedDefaultSections($home);
            $pages = TenantPage::where('tenant_id', $tenant->id)->get();
        }

        $splashEnabled = \App\Support\SplashSettings::enabled($tenant);
        $splashRows = $pages->whereNotNull('splash_page_id')->values();

        $welcome = \App\Support\WelcomePage::settings($tenant);

        return view('tenant.pages.index', compact('pages', 'splashEnabled', 'splashRows', 'welcome'));
    }

    /**
     * the site-wide holding page settings.
     */
    public function saveWelcome(Request $request)
    {
        $tenant = tenant();

        $data = $request->validate([
            'welcome_enabled'   => 'nullable|boolean',
            'welcome_headline'  => 'nullable|string|max:120',
            'welcome_message'   => 'nullable|string|max:400',
            'welcome_cta_label' => 'nullable|string|max:40',
            'welcome_cta_url'   => 'nullable|string|max:255',
            'welcome_logo'      => 'nullable|string|in:auto,main,light,none',
            'welcome_allow'     => 'nullable|array',
            'welcome_allow.*'   => 'string|in:' . implode(',', array_keys(\App\Support\WelcomePage::ALLOWABLE)),
        ]);

        $settings = (array) ($tenant->settings ?? []);
        $settings['welcome_enabled']   = (bool) ($data['welcome_enabled'] ?? false);
        $settings['welcome_headline']  = $data['welcome_headline'] ?? null;
        $settings['welcome_message']   = $data['welcome_message'] ?? null;
        $settings['welcome_cta_label'] = $data['welcome_cta_label'] ?? null;
        $settings['welcome_cta_url']   = $data['welcome_cta_url'] ?? null;
        $settings['welcome_logo']      = $data['welcome_logo'] ?? 'auto';
        $settings['welcome_allow']     = array_values($data['welcome_allow'] ?? []);
        $tenant->settings = $settings;
        $tenant->save();

        return back()->with('success', $settings['welcome_enabled']
            ? 'Welcome page is on — visitors see it instead of your site. You still see the real site while signed in.'
            : 'Welcome page is off — your published pages are reachable again.');
    }

    /** see it as a visitor would, without switching it on. */
    public function previewWelcome()
    {
        $tenant = tenant();
        return view('public.welcome', ['w' => \App\Support\WelcomePage::settings($tenant)]);
    }

    /**
     * save the pairing table.
     *
     * Rows are "when someone visits page A, show them splash B". The whole
     * set is replaced on save: anything not submitted is cleared, which is
     * what makes removing a row in the UI actually remove it.
     */
    public function saveSplash(Request $request)
    {
        $tenant = tenant();

        $data = $request->validate([
            'splash_enabled'          => 'nullable|boolean',
            'rows'                    => 'nullable|array|max:20',
            'rows.*.visit_page_id'    => 'required|string',
            'rows.*.splash_page_id'   => 'required|string',
            'rows.*.mode'             => 'required|in:overlay,page',
            'rows.*.style'            => 'required|in:full,sheet',
            'rows.*.frequency'        => 'required|in:session,7,30,always',
            'rows.*.starts_at'        => 'nullable|date',
            'rows.*.ends_at'          => 'nullable|date|after_or_equal:rows.*.starts_at',
        ]);

        $rows  = $data['rows'] ?? [];
        $pages = TenantPage::where('tenant_id', $tenant->id)->get()->keyBy('id');

        // Validate before writing anything, so a bad row cannot leave the
        // table half-saved.
        $seen = [];
        foreach ($rows as $r) {
            $visit  = $pages[$r['visit_page_id']]  ?? null;
            $splash = $pages[$r['splash_page_id']] ?? null;

            if (! $visit || ! $splash) {
                return back()->with('flash_error', 'One of those pages no longer exists — reload and try again.');
            }
            if ($visit->id === $splash->id) {
                return back()->with('flash_error', 'A page cannot be its own splash: "' . $visit->title . '".');
            }
            if (isset($seen[$visit->id])) {
                return back()->with('flash_error', '"' . $visit->title . '" is listed twice. Each page can have one splash.');
            }
            $seen[$visit->id] = true;
        }

        DB::transaction(function () use ($tenant, $rows, $data) {
            // Clear every pairing and every is_splash flag, then rewrite from
            // the submitted set.
            TenantPage::where('tenant_id', $tenant->id)->update([
                'splash_page_id'   => null,
                'is_splash'        => false,
                'splash_starts_at' => null,
                'splash_ends_at'   => null,
            ]);

            foreach ($rows as $r) {
                TenantPage::where('tenant_id', $tenant->id)->where('id', $r['visit_page_id'])->update([
                    'splash_page_id'   => $r['splash_page_id'],
                    'splash_mode'      => $r['mode'],
                    'splash_style'     => $r['style'],
                    'splash_frequency' => $r['frequency'],
                    'splash_starts_at' => $r['starts_at'] ?: null,
                    'splash_ends_at'   => $r['ends_at'] ?: null,
                ]);

                // Being used as a splash keeps a page out of the navigation.
                TenantPage::where('tenant_id', $tenant->id)->where('id', $r['splash_page_id'])->update([
                    'is_splash'  => true,
                    'is_in_nav'  => false,
                ]);
            }

            $settings = (array) ($tenant->settings ?? []);
            $settings['splash_enabled'] = (bool) ($data['splash_enabled'] ?? false);
            $tenant->settings = $settings;
            $tenant->save();
        });

        return back()->with('flash', 'Splash settings saved.');
    }

    private function editPage($tenant, string $id)
    {
        $page = TenantPage::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $sections = TenantPageSection::where('page_id', $page->id)->orderBy('sort_order')->get();
        $navItems = TenantNavItem::where('tenant_id', $tenant->id)->orderBy('sort_order')->get();
        $sectionTypes = array_keys(self::DEFAULTS);

        // published pages for the nav editor's
        // "Add from existing pages" picker on the initial server render.
        $availablePages = TenantPage::where('tenant_id', $tenant->id)
            ->where('is_published', true)
            ->orderBy('nav_order')
            ->get(['id', 'title', 'slug', 'is_home']);

        $brandKit = $this->brandKitFor($tenant);

        // the Booking page (slug "book") gets a marketing-scoped
        // gallery; its booking_embed pivot is protected in the delete handler.
        $isBookingExtras = ($page->slug === 'book');

        return view('tenant.pages.edit', compact('page', 'sections', 'navItems', 'sectionTypes', 'availablePages', 'brandKit', 'isBookingExtras'));
    }

    /**
     * Render the page being edited inside the builder's
     * preview iframe. Authenticated + same-origin (lives in the admin group),
     * and it does NOT filter is_published, so DRAFT pages preview correctly.
     * Mirrors PublicController::renderPage()'s data so public.page renders
     * exactly as the live site will.
     */
    public function preview(Request $request, string $id)
    {
        $tenant = tenant();

        $page = TenantPage::where('tenant_id', $tenant->id)
            ->where('id', $id)
            ->firstOrFail();

        $sections = $page->sections()->where('is_visible', true)->get();
        $sections = TenantPageSection::withInheritedChrome($sections, $page->tenant_id, $page->id);

        // the Booking page's builder preview mirrors /book:
        // when the booking editor's "Hide CTA band" is on, suppress it on the
        // inherited footer chrome so preview and live match.
        if ($page->slug === 'book' && (($tenant->settings['booking_hide_cta'] ?? '0') === '1')) {
            $sections = $sections->map(function ($sec) {
                if ($sec->section_type === 'footer') {
                    $sec->content = array_merge($sec->content ?? [], ['cta_band' => false]);
                }
                return $sec;
            });
        }

        $navItems = TenantNavItem::forSite((string) $tenant->id);
        $navDraft = \App\Support\BuilderDraft::navRows((string) $page->id);
        if ($navDraft !== null) $navItems = \App\Support\ShopNav::previewItems((string) $tenant->id, $navDraft);
        // MARKER-SHOP-MENU-GROUPS: unsaved groups show in the preview too
        $navGroupsDraft = \App\Support\BuilderDraft::navGroups((string) $page->id);
        if ($navGroupsDraft !== null) app()->instance('shopnav.preview_groups', \App\Support\ShopNav::cleanGroups($navGroupsDraft));

        $catalog = TenantServiceCategory::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with(['items' => function ($q) {
                $q->where('is_active', true)->orderBy('sort_order')
                  ->with(['serviceAddons' => function ($sa) { $sa->orderBy('sort_order')->with('addon'); }]);
            }])
            ->get();

        // ?over=1 composites this page's splash on top, so
        // the settings screen previews what a visitor actually gets rather
        // than the splash page in isolation. Ignores the cookie and the date
        // window on purpose: the shop is asking to see it.
        $splashPage = null; $splashSections = null; $splashCfg = [];
        if ($request->boolean('over') && $page->splash_page_id) {
            $splashPage = TenantPage::where('tenant_id', $tenant->id)
                ->where('id', $page->splash_page_id)->first();

            if ($splashPage) {
                $splashSections = $splashPage->sections()->where('is_visible', true)->get();
                $splashSections = TenantPageSection::withInheritedChrome(
                    $splashSections, $splashPage->tenant_id, $splashPage->id
                );
                $splashCfg = [
                    'style'     => in_array($page->splash_style, ['full','sheet'], true) ? $page->splash_style : 'full',
                    'frequency' => 'always',   // never let a preview write a cookie
                    'cookie'    => 'intake_splash_preview',
                ];

                // In page mode the visitor never sees this page, so neither
                // should the preview.
                if ($page->splash_mode === 'page') {
                    $sections = $splashSections;
                    $splashPage = null; $splashSections = null; $splashCfg = [];
                }
            }
        }

        $sections = \App\Support\BuilderDraft::apply($sections, (string) $page->id);
        // only the builder preview gets the section
        // anchors and the click-to-select bridge; the public page stays clean.
        $builderPreview = true;

        return view('public.page', compact(
            'page', 'sections', 'navItems', 'catalog',
            'splashPage', 'splashSections', 'splashCfg', 'builderPreview'
        ));
    }

    public function store(Request $request)
    {
        $tenant = tenant();

        // nav-link save lands here (op=update_nav, no `update`
        // field), so handle it before the new-page validator below 422s on the
        // missing title. Empty-list guard prevents a bad save wiping the nav.
        if ($request->input('op') === 'update_nav') {
            // intake.works' menu is edited on Navigation only.
            if ($tenant && ($tenant->is_platform ?? false)) {
                return response()->json(['success' => false, 'error' => 'The intake.works menu is edited on Site & content › Navigation.'], 409);
            }
            // rows may be pages; each has a style and side.
            $snPages = \App\Support\ShopNav::pages((string) $tenant->id);
            $posted  = array_values(array_filter((array) $request->input('nav_items', []), 'is_array'));
            $items   = collect($posted)->map(fn ($it) => \App\Support\ShopNav::clean($it, $snPages));
            $bad     = $items->search(fn ($it) => $it === null);
            if ($bad !== false) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Item ' . ($bad + 1) . ' needs a label and an address starting with /, https://, mailto: or tel: — or its page was deleted.',
                ], 422);
            }
            $items = $items->values();

            // MARKER-SHOP-MENU-GROUPS: the groups save with the menu; a link whose group is gone goes back in the bar
            $snGroups = $request->has('nav_groups')
                ? \App\Support\ShopNav::cleanGroups((array) (json_decode((string) $request->input('nav_groups'), true) ?: []))
                : \App\Support\ShopNav::groups($tenant);
            $snKeys = array_column($snGroups, 'key');
            $items = $items->map(fn ($it) => ($it['group_key'] && ! in_array($it['group_key'], $snKeys, true))
                ? array_merge($it, ['group_key' => null, 'description' => null, 'icon' => null]) : $it);
            // MARKER-SHOP-LOCATIONS: the Locations row only exists with its group; ordinary links leave that group
            $snLocKeys = array_column(array_filter($snGroups, fn ($g) => ($g['kind'] ?? '') === 'locations'), 'key');
            $items = $items->filter(fn ($it) => $it['url'] !== \App\Support\ShopNav::LOC_URL || in_array($it['group_key'], $snLocKeys, true))
                ->map(fn ($it) => ($it['url'] !== \App\Support\ShopNav::LOC_URL && $it['group_key'] && in_array($it['group_key'], $snLocKeys, true))
                    ? array_merge($it, ['group_key' => null, 'description' => null, 'icon' => null]) : $it)
                ->values();

            if ($items->isEmpty()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Refusing to save an empty navigation. Add at least one link.',
                ], 422);
            }

            \App\Models\Tenant\TenantNavItem::where('tenant_id', $tenant->id)->delete();
            foreach ($items as $i => $item) {
                \App\Models\Tenant\TenantNavItem::create($item + ['tenant_id' => $tenant->id, 'sort_order' => $i]);
            }

            $snSettings = $tenant->settings ?? [];
            $snSettings['shop_menu'] = array_merge((array) ($snSettings['shop_menu'] ?? []), ['groups' => $snGroups]);
            $tenant->settings = $snSettings;
            $tenant->save();

            return response()->json(['ok' => true, 'count' => $items->count()]);
        }

        if ($request->has('section_op')) {
            return $this->handleSectionOp($tenant, $request);
        }

        if ($request->has('update')) {
            return $this->handlePageUpdate($tenant, $request->input('update'), $request);
        }

        if ($request->has('delete')) {
            return $this->handlePageDelete($tenant, $request->input('delete'));
        }

        $request->validate(['title' => ['required', 'string', 'max:191']]);

        $slug = Str::slug($request->input('title'));
        $i = 1;
        $base = $slug;
        while (TenantPage::where('tenant_id', $tenant->id)->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }

        $page = TenantPage::create([
            'tenant_id' => $tenant->id,
            'title' => $request->input('title'),
            'slug' => $slug,
            'is_home' => false,
            'is_published' => false,
            'is_in_nav' => true,
            'nav_order' => TenantPage::where('tenant_id', $tenant->id)->max('nav_order') + 1,
        ]);

        // open new pages with an editable starter layout.
        $this->seedStarterSections($page);

        return redirect()->route('tenant.pages.index', ['edit' => $page->id])
            ->with('success', 'Page created with a starter layout — edit each section, then publish.');
    }

    // edit() renders the v2 chrome directly.
    // Also serves the inspector partial when called with ?_inspector={section_id} —
    // the v2 right pane fetches just the rendered _section.blade.php for the
    // selected section via AJAX so we don't reload the whole page on selection.
    //
    // Phase 2: per-type editor partials at
    //   resources/views/tenant/pages/sections/_{type}.blade.php
    // take precedence when they exist. The legacy _section.blade.php is the
    // fallback for types we haven't migrated yet. This lets us rebuild one
    // section type at a time without breaking the others.
    public function edit(Request $request, string $id)
    {
        $tenant = tenant();

        if ($request->has('_inspector')) {
            $page = TenantPage::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
            $section = TenantPageSection::where('page_id', $page->id)
                ->where('id', $request->input('_inspector'))
                ->firstOrFail();
            // redraw with this session's unsaved edits when asked.
            if ($request->boolean('_draft')) {
                \App\Support\BuilderDraft::apply(collect([$section]), (string) $page->id);
            }

            $perType = 'tenant.pages.sections._' . $section->section_type;
            if (view()->exists($perType)) {
                // extra context per section type. The
                // services editor needs a list of available service categories
                // to populate its category filter. Other types pass through
                // with no extras (keeps the contract minimal).
                $extras = [];
                // booking-extras context enables the slot picker.
                $extras['isBookingExtras'] = ($page->slug === 'book');
                // rentals showcase editor needs the
                // rental categories for its filter select.
                // products showcase editor needs the
                // inventory categories that actually contain published items.
                if ($section->section_type === 'products_showcase') {
                    $extras['productCategories'] = \App\Models\Tenant\TenantInventoryCategory::where('tenant_id', $tenant->id)
                        ->whereIn('id', \App\Models\Tenant\TenantInventoryItem::where('tenant_id', $tenant->id)
                            ->where('is_active', true)->where('show_online', true)
                            ->select('category_id'))
                        ->orderBy('name')
                        ->get(['id', 'name']);
                }
                if ($section->section_type === 'post_feed') { // MARKER-POSTS
                    $extras['postFeeds'] = \App\Models\Tenant\TenantPost::feedsFor($tenant->id);
                }
                if ($section->section_type === 'market_movers') {
                    $extras['mfAvailable'] = \App\Support\MovingFast::available($tenant);
                    $extras['mfVendors'] = $extras['mfAvailable'] ? \App\Support\MovingFast::vendors($tenant) : [];
                }
                if ($section->section_type === 'rentals_showcase') {
                    $extras['rentalCategories'] = \App\Models\Tenant\TenantRentalCategory::where('tenant_id', $tenant->id)
                        ->whereNull('archived_at')
                        ->orderBy('sort_order')->orderBy('name')
                        ->get(['id', 'name']);
                }
                // spotlight picks a model; categories
                // section lists every category (with live unit counts) as
                // checkboxes the tenant toggles + drags into order.
                if ($section->section_type === 'rental_spotlight') {
                    $extras['rentalModels'] = \App\Models\Tenant\TenantRentalModel::where('tenant_id', $tenant->id)
                        ->whereNull('archived_at')
                        ->with('category:id,name')
                        ->orderBy('sort_order')->orderBy('name')
                        ->get(['id', 'name', 'category_id']);
                }
                if ($section->section_type === 'rental_categories') {
                    $extras['rentalCategories'] = \App\Models\Tenant\TenantRentalCategory::where('tenant_id', $tenant->id)
                        ->whereNull('archived_at')
                        ->withCount(['units as live_unit_count' => fn ($u) => $u->whereNull('archived_at')
                            ->where('status', '!=', 'retired')
                            ->where('available_for_rent', true)])
                        ->orderBy('sort_order')->orderBy('name')
                        ->get(['id', 'name']);
                    // tile photos come from the fleet:
                    // per category, the models that actually have a photo.
                    $extras['rentalModelPhotos'] = \App\Models\Tenant\TenantRentalModel::where('tenant_id', $tenant->id)
                        ->whereNull('archived_at')
                        ->whereNotNull('image_url')
                        ->orderBy('sort_order')->orderBy('name')
                        ->get(['id', 'name', 'category_id', 'image_url'])
                        ->groupBy('category_id');
                }
                if ($section->section_type === 'services') {
                    $extras['categories'] = \App\Models\Tenant\TenantServiceCategory::where('tenant_id', $tenant->id)
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->get(['id', 'name', 'slug']);
                }
                // feature_grid cards can link to a service.
                if ($section->section_type === 'feature_grid') {
                    $extras['services'] = \App\Models\Tenant\TenantServiceItem::where('tenant_id', $tenant->id)
                        ->where('is_active', true)
                        ->orderBy('sort_order')->orderBy('name')
                        ->get(['id', 'name', 'description', 'price_cents']);
                }
                // nav editor needs the current tenant
                // nav items (global, not per-page) so the link list editor
                // can render. Saved via the existing update_nav op.
                if ($section->section_type === 'nav') {
                    $extras['navItems'] = \App\Models\Tenant\TenantNavItem::where('tenant_id', $tenant->id)
                        ->orderBy('sort_order')
                        ->get(['id', 'label', 'url', 'is_external', 'open_in_new_tab', 'sort_order']);
                    // List of available pages so the user can pick from existing
                    // page URLs instead of typing them by hand.
                    $extras['availablePages'] = TenantPage::where('tenant_id', $tenant->id)
                        ->where('is_published', true)
                        ->orderBy('nav_order')
                        ->get(['id', 'title', 'slug', 'is_home']);
                }
                // the shared control is appended to
                // the fragment too, or it would vanish the moment you clicked
                // a different section (this response replaces the body).
                // placed inside the Design tab.
                return \App\Support\InspectorOverlap::place(
                    view($perType, array_merge(
                        ['section' => $section, 'c' => $section->content ?? []],
                        $extras
                    ))->render(),
                    view('tenant.pages.sections._overlap', ['section' => $section])->render()
                );
            }
            return view('tenant.pages._section', ['section' => $section])->render();
        }

        return $this->editPage($tenant, $id);
    }

    public function update(Request $request, string $id)      { return $this->handlePageUpdate(tenant(), $id, $request); }
    public function destroy(Request $request, string $id)     { return $this->handlePageDelete(tenant(), $id); }
    public function addSection(Request $request, string $id)  { $request->merge(['section_op' => 'add', 'page_id' => $id]); return $this->handleSectionOp(tenant(), $request); }
    public function updateSection(Request $request, string $id, string $sid) { $request->merge(['section_op' => 'update', 'page_id' => $id, 'section_id' => $sid]); return $this->handleSectionOp(tenant(), $request); }
    public function deleteSection(Request $request, string $id, string $sid) { $request->merge(['section_op' => 'delete', 'page_id' => $id, 'section_id' => $sid]); return $this->handleSectionOp(tenant(), $request); }
    public function reorderSections(Request $request, string $id)            { $request->merge(['section_op' => 'reorder', 'page_id' => $id]); return $this->handleSectionOp(tenant(), $request); }

    private function handlePageUpdate($tenant, string $id, Request $request)
    {
        $page = TenantPage::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $op = $request->input('op', 'update_page');

        if ($op === 'update_page') {
            app(\App\Services\Tenant\PageRevisionService::class)
                ->snapshot($page, 'Edited page settings');
        }

        // a single-purpose op so a publish click can't
        // carry stale title/meta values from a form the user never opened.
        if ($op === 'set_published') {
            $want = (bool) $request->input('is_published', 0);

            if ($want && $page->sections()->count() === 0) {
                $msg = 'Add at least one section before publishing — an empty page is worse than no page.';
                if ($request->expectsJson()) return response()->json(['ok' => false, 'error' => $msg], 422);
                return back()->with('error', $msg);
            }

            app(\App\Services\Tenant\PageRevisionService::class)
                ->snapshot($page, $want ? 'Published' : 'Unpublished');

            $page->update([
                'is_published' => $want,
                'published_at' => $want ? ($page->published_at ?? now()) : null,
            ]);

            $msg = $want
                ? $page->title . ' is live at ' . ($page->is_home ? '/' : '/' . $page->slug) . '.'
                : $page->title . ' is back to a draft — visitors can no longer reach it.';

            if ($request->expectsJson()) return response()->json(['ok' => true, 'is_published' => $want]);
            return back()->with('success', $msg);
        }

        // MARKER-SITE-SCRIPTS: the builder's Site scripts panel — the GA4 ID (managers)
        // and outside scripts (owners only, since they run raw on the shop's site)
        if ($op === 'set_site_scripts') {
            $me = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
            if (! $me || ! $me->isManager() || ($tenant->is_platform ?? false)) {
                return response()->json(['ok' => false, 'error' => 'Manager or owner access required.'], 403);
            }
            $ga = trim((string) $request->input('analytics_ga4_id', ''));
            if ($ga !== '' && ! preg_match('/^(G-|UA-)[A-Z0-9]{4,20}$/i', $ga)) {
                return response()->json(['ok' => false, 'error' => 'GA-4 measurement IDs start with G- (or UA- for legacy). Example: G-XXXXXXXXXX'], 422);
            }
            $settings = $tenant->settings ?? [];
            if ($ga === '') unset($settings['analytics_ga4_id']); else $settings['analytics_ga4_id'] = $ga;
            if ($me->isOwner() && $request->has('scripts')) {
                $posted = json_decode((string) $request->input('scripts'), true);
                if (! is_array($posted)) return response()->json(['ok' => false, 'error' => 'The script list could not be read. Reload and try again.'], 422);
                if (count($posted) > \App\Support\SiteScripts::MAX) return response()->json(['ok' => false, 'error' => 'Up to ' . \App\Support\SiteScripts::MAX . ' scripts.'], 422);
                $clean = \App\Support\SiteScripts::clean($posted);
                if ($clean['error']) return response()->json(['ok' => false, 'error' => $clean['error']], 422);
                $settings['site_scripts'] = $clean['rows'];
                $settings['site_scripts_preview'] = $request->boolean('preview');
            }
            $tenant->settings = $settings;
            $tenant->save();
            return response()->json(['ok' => true, 'scripts' => \App\Support\SiteScripts::all($tenant), 'ga4' => $ga]);
        }

        // the widest any section on this page can go
        // (marketing pages). null = the site default, 1080.
        if ($op === 'set_page_width') {
            $w = (int) $request->input('page_width', 0);
            // MARKER-SHOP-PAGE-WIDTH: intake.works' standard is 1080, a shop's 1200
            $wDef = ($tenant && ($tenant->is_platform ?? false)) ? 1080 : 1200;
            if (! in_array($w, [0, 960, $wDef, 1280, 1440], true)) {
                return response()->json(['ok' => false, 'error' => 'Pick one of the listed widths.'], 422);
            }
            $w = ($w === 0 || $w === $wDef) ? null : $w;
            if ((int) $page->page_width !== (int) $w) {
                app(\App\Services\Tenant\PageRevisionService::class)
                    ->snapshot($page, 'Changed page width');
                $page->update(['page_width' => $w]);
            }
            return response()->json(['ok' => true, 'page_width' => $w ?? $wDef]);
        }

        // the builder's Search & sharing panel.
        // Single-purpose like set_published: it writes these three fields and
        // nothing else, so a stale value from another control can't ride along.
        if ($op === 'set_search_sharing') {
            $data = $request->validate([
                'meta_title'       => ['nullable', 'string', 'max:120'],
                'meta_description' => ['nullable', 'string', 'max:320'],
                'og_image_url'     => ['nullable', 'string', 'max:500'],
            ]);

            $rawImg = trim((string) ($data['og_image_url'] ?? ''));
            $img    = \App\Support\Brand::storageRelative($rawImg);
            if ($rawImg !== '' && $img === null) {
                $msg = 'That image address cannot be used. Choose an image from the library.';
                if ($request->expectsJson()) return response()->json(['ok' => false, 'error' => $msg], 422);
                return back()->with('error', $msg);
            }

            app(\App\Services\Tenant\PageRevisionService::class)
                ->snapshot($page, 'Edited search & sharing');

            $title = trim((string) ($data['meta_title'] ?? ''));
            $desc  = trim((string) ($data['meta_description'] ?? ''));
            $page->update([
                'meta_title'       => $title !== '' ? $title : null,
                'meta_description' => $desc !== '' ? $desc : null,
                'og_image_url'     => $img,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok'        => true,
                    'image_url' => \App\Support\Brand::storagePublicUrl($page->og_image_url),
                ]);
            }
            return back()->with('success', 'Search & sharing saved.');
        }

        // set_in_nav removed: the menu is edited in the Nav section.

        if ($op === 'update_page') {
            $page->update([
                'title'            => $request->input('title', $page->title),
                'meta_title'       => $request->input('meta_title'),
                'meta_description' => $request->input('meta_description'),
                'is_published'     => (bool) $request->input('is_published', 0),
                'published_at'     => (bool) $request->input('is_published', 0)
                                        ? ($page->published_at ?? now()) : null,
                'is_in_nav'        => (bool) $request->input('is_in_nav', 1),
            ]);

            if ($request->expectsJson()) return response()->json(['ok' => true]);
            return back()->with('success', 'Page settings saved.');
        }

        if ($op === 'update_nav') {
            // extended to save is_external + open_in_new_tab
            // (model already supports these; v1 update_nav was just dropping them).
            TenantNavItem::where('tenant_id', $tenant->id)->delete();
            foreach ($request->input('nav_items', []) as $i => $item) {
                if (empty($item['label'])) continue;
                TenantNavItem::create([
                    'tenant_id'       => $tenant->id,
                    'label'           => $item['label'],
                    'url'             => $item['url'] ?? '/',
                    'is_external'     => filter_var($item['is_external']    ?? false, FILTER_VALIDATE_BOOLEAN),
                    'open_in_new_tab' => filter_var($item['open_in_new_tab'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'sort_order'      => $i,
                ]);
            }

            if ($request->expectsJson()) return response()->json(['ok' => true]);
            return back()->with('success', 'Navigation saved.');
        }

        return back();
    }

    private function handlePageDelete($tenant, string $id)
    {
        $page = TenantPage::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        if ($page->is_home) return back()->with('error', 'Cannot delete the home page.');
        if ($page->slug === 'book') return back()->with('error', 'The Booking page cannot be deleted.');

        // the revision outlives the page (no FK on page_id),
        // so History can rebuild a deleted page.
        app(\App\Services\Tenant\PageRevisionService::class)
            ->snapshot($page, 'Deleted page "' . $page->title . '"', true);

        $page->delete();
        return redirect()->route('tenant.pages.index')->with('success', 'Page deleted.');
    }

    private function handleSectionOp($tenant, Request $request)
    {
        $op = $request->input('section_op');
        $pageId = $request->input('page_id');
        $page = TenantPage::where('tenant_id', $tenant->id)->where('id', $pageId)->firstOrFail();

        // unsaved edits for the builder preview only.
        // Session, not database; no revision snapshot.
        if ($op === 'draft') {
            $sid = (string) $request->input('section_id');
            TenantPageSection::where('page_id', $page->id)->where('id', $sid)->firstOrFail();
            $content = $request->input('content', []);
            if (! is_array($content)) $content = [];
            $content = array_map(fn ($v) => $v === null ? '' : $v, $content); // emptied stays emptied
            foreach (self::ARRAY_FIELDS as $fld) {
                if (isset($content[$fld]) && is_string($content[$fld])) {
                    $decoded = json_decode($content[$fld], true);
                    $content[$fld] = is_array($decoded) ? $decoded : [];
                }
            }
            // MARKER-WEB-TEMPLATES: changing the menu bar / hero / footer layout pins it, even in preview
            $draftSec = TenantPageSection::where('page_id', $page->id)->where('id', $sid)->first();
            if ($draftSec) $content = \App\Support\SiteLook::pin($draftSec->section_type, (array) ($draftSec->content ?? []), $content);
            \App\Support\BuilderDraft::put((string) $page->id, $sid, $content);
            // the menu list rides along so the preview shows it unsaved.
            if ($request->filled('nav_rows')) {
                $navRows = json_decode((string) $request->input('nav_rows'), true);
                $navGroups = $request->filled('nav_groups') ? json_decode((string) $request->input('nav_groups'), true) : null; // MARKER-SHOP-MENU-GROUPS
                if (is_array($navRows)) \App\Support\BuilderDraft::putNav((string) $page->id, $navRows, is_array($navGroups) ? $navGroups : null);
            }
            return response()->json(['success' => true]);
        }
        if ($op === 'draft_clear') {
            \App\Support\BuilderDraft::clear((string) $page->id);
            return response()->json(['success' => true]);
        }

        // copy a section to this person's clipboard
        // (30 min), to paste on another page of the same site. Reads only.
        if ($op === 'copy') {
            $sid = (string) $request->input('section_id');
            $section = TenantPageSection::where('page_id', $page->id)->where('id', $sid)->firstOrFail();
            $label = $this->sectionLabel($page, $sid);
            \App\Support\SectionClipboard::copy($page, $section, $label);
            return response()->json([
                'success'   => true,
                'label'     => $label,
                'from_page' => $page->title ?: ($page->slug ?: 'home'),
                'minutes'   => \App\Support\SectionClipboard::TTL_MINUTES,
            ]);
        }

        // capture BEFORE the change, labelled with what is
        // about to happen. 'add' is skipped: adding a section is undone by
        // deleting it, and snapshotting every add buries the useful points.
        if ($op !== 'add' && $op !== 'paste') {
            $label = match ($op) {
                'delete'  => 'Deleted ' . $this->sectionLabel($page, $request->input('section_id')),
                'reorder' => 'Reordered sections',
                default   => 'Edited ' . $this->sectionLabel($page, $request->input('section_id')),
            };
            app(\App\Services\Tenant\PageRevisionService::class)
                ->snapshot($page, $label, $op === 'delete');
        }

        if ($op === 'add') {
            $type = $request->input('type', 'hero');
            if (!array_key_exists($type, self::DEFAULTS)) {
                return response()->json(['error' => 'Unknown section type.'], 422);
            }
            if ($type === 'market_movers' && ! \App\Support\MovingFast::available($tenant)) {
                return response()->json(['error' => 'Moving fast needs the online store add-on with your store switched on.'], 422);
            }
            $section = TenantPageSection::create([
                'page_id' => $page->id, 'tenant_id' => $tenant->id,
                // MARKER-SHOP-PORT4: shops start from neutral example copy (App\Support\ShopSectionDefaults)
                'section_type' => $type, 'content' => \App\Support\ShopSectionDefaults::content($tenant, $type, self::DEFAULTS[$type]),
                'padding' => 'normal', 'is_visible' => true,
                'sort_order' => TenantPageSection::where('page_id', $page->id)->max('sort_order') + 1,
            ]);
            return response()->json(['success' => true, 'id' => $section->id, 'type' => $type]);
        }

        // paste the clipboard section at the end of this
        // page, as a fresh section. Same-site only; the clipboard stays, so
        // the same section can be pasted on several pages.
        if ($op === 'paste') {
            $clip = \App\Support\SectionClipboard::peek((string) $tenant->id);
            if (! $clip) {
                return response()->json(['success' => false, 'error' => 'Nothing to paste — the copy has expired or came from another site.'], 422);
            }
            if (! array_key_exists($clip['section_type'], self::DEFAULTS)) {
                return response()->json(['success' => false, 'error' => 'That section type cannot be added here.'], 422);
            }
            if ($clip['section_type'] === 'market_movers' && ! \App\Support\MovingFast::available($tenant)) {
                return response()->json(['success' => false, 'error' => 'Moving fast needs the online store add-on with your store switched on.'], 422);
            }
            $section = TenantPageSection::create([
                'page_id'      => $page->id,
                'tenant_id'    => $tenant->id,
                'section_type' => $clip['section_type'],
                'content'      => $clip['content'] ?? [],
                'bg_color'     => $clip['bg_color'] ?? null,
                'padding'      => $clip['padding'] ?? 'normal',
                'is_visible'   => (bool) ($clip['is_visible'] ?? true),
                'sort_order'   => TenantPageSection::where('page_id', $page->id)->max('sort_order') + 1,
            ]);
            return response()->json(['success' => true, 'id' => $section->id, 'type' => $section->section_type]);
        }

        if ($op === 'update') {
            $sid = $request->input('section_id');
            $section = TenantPageSection::where('page_id', $page->id)->where('id', $sid)->firstOrFail();
            $content = $request->input('content', []);
            if (!is_array($content)) $content = [];
            $content = array_map(fn ($v) => $v === null ? '' : $v, $content); // emptied stays emptied

            // Decode JSON strings for known array fields. The editor uses JSON
            // textareas for array-of-objects fields (features, steps, plans,
            // etc.) and posts them as hidden inputs with stringified JSON.
            foreach (self::ARRAY_FIELDS as $f) {
                if (isset($content[$f]) && is_string($content[$f])) {
                    $decoded = json_decode($content[$f], true);
                    $content[$f] = is_array($decoded) ? $decoded : [];
                }
            }

            // a saved button list replaces the old
            // single-button fields for good, so nothing can rebuild a removed button.
            if ($section->section_type === 'hero' && array_key_exists('buttons', $content)) {
                foreach (['cta_primary_label', 'cta_primary_url', 'cta_secondary_label', 'cta_secondary_url'] as $legacy) {
                    $content[$legacy] = '';
                }
            }
            // same for the CTA banner's old single button.
            if ($section->section_type === 'cta_banner' && array_key_exists('buttons', $content)) {
                $content['cta_label'] = ''; $content['cta_url'] = '';
            }

            // MARKER-WEB-TEMPLATES: a shop that changes this section's layout keeps its own from then on
            $content = \App\Support\SiteLook::pin($section->section_type, (array) ($section->content ?? []), $content);
            $section->update([
                'content'   => array_merge($section->content ?? [], $content),
                'bg_color'  => $request->input('bg_color'),
                'padding'   => $request->input('padding', 'normal'),
                'is_visible'=> (bool) $request->input('is_visible', 1),
            ]);
            \App\Support\BuilderDraft::forget((string) $page->id, (string) $sid);
            return response()->json(['success' => true]);
        }

        if ($op === 'delete') {
            $sid = $request->input('section_id');
            // the booking_embed pivot on the Booking page anchors
            // the before/after split for /book; it cannot be deleted.
            if ($page->slug === 'book') {
                $target = TenantPageSection::where('page_id', $page->id)->where('id', $sid)->first();
                if ($target && $target->section_type === 'booking_embed') {
                    return response()->json(['success' => false, 'error' => 'The booking form section cannot be removed from the Booking page.'], 422);
                }
            }
            TenantPageSection::where('page_id', $page->id)->where('id', $sid)->delete();
            return response()->json(['success' => true]);
        }

        // section duplicate. Clones the source section's
        // content + meta and inserts it right after the source in sort order.
        // Subsequent sections get bumped down by 1 so the new clone slots in.
        if ($op === 'duplicate') {
            $sid = $request->input('section_id');
            $source = TenantPageSection::where('page_id', $page->id)->where('id', $sid)->firstOrFail();
            $insertAt = $source->sort_order + 1;

            // Bump everything at or after the insert slot down by 1.
            TenantPageSection::where('page_id', $page->id)
                ->where('sort_order', '>=', $insertAt)
                ->increment('sort_order');

            $clone = TenantPageSection::create([
                'page_id'      => $page->id,
                'tenant_id'    => $tenant->id,
                'section_type' => $source->section_type,
                'content'      => $source->content ?? [],
                'bg_color'     => $source->bg_color,
                'padding'      => $source->padding ?? 'normal',
                'is_visible'   => $source->is_visible,
                'sort_order'   => $insertAt,
            ]);
            return response()->json(['success' => true, 'id' => $clone->id, 'type' => $clone->section_type]);
        }

        if ($op === 'reorder') {
            $order = $request->input('order', []);
            foreach ($order as $i => $sectionId) {
                TenantPageSection::where('page_id', $page->id)->where('id', $sectionId)->update(['sort_order' => $i]);
            }
            return response()->json(['success' => true]);
        }

        return response()->json(['error' => 'Unknown section operation.'], 422);
    }

    /**
     * Seed a universal starter layout for a brand-new page
     * so it opens editable instead of blank. Content comes from DEFAULTS, so
     * every seeded section already shows example copy the tenant can replace.
     */
    private function seedStarterSections(TenantPage $page): void
    {
        $types = ['hero', 'text_image', 'cta_banner']; // PB1: chrome inherited, not seeded
        foreach ($types as $i => $type) {
            TenantPageSection::create([
                'page_id' => $page->id, 'tenant_id' => $page->tenant_id,
                'section_type' => $type, 'content' => self::DEFAULTS[$type] ?? [],
                'padding' => 'normal', 'is_visible' => true, 'sort_order' => $i,
            ]);
        }
    }

    // ════════════════════════════════════════════════════════════════════
    // Brand Kit (storage-only reference palette).
    // Saved per-tenant in settings['brand_kit']; surfaced as a floating card in
    // the builder to copy from. Does not theme sections. Seeded from the
    // tenant's existing brand colors when nothing has been saved yet.
    // ════════════════════════════════════════════════════════════════════
    public const BRAND_KIT_MAX = 16;

    private function brandKitFor($tenant): array
    {
        $saved = $tenant->settings['brand_kit'] ?? null;
        if (is_array($saved) && count($saved)) {
            return array_values(array_map(function ($c) {
                return [
                    'name'  => (string) ($c['name'] ?? 'Color'),
                    'value' => (string) ($c['value'] ?? '#000000'),
                    'role'  => (string) ($c['role'] ?? ''),
                ];
            }, $saved));
        }
        return [
            ['name' => 'Accent',     'value' => $tenant->accent_color ?: '#BEF264', 'role' => 'accent'],
            ['name' => 'Text',       'value' => $tenant->text_color   ?: '#111111', 'role' => 'text'],
            ['name' => 'Background', 'value' => $tenant->bg_color     ?: '#FFFFFF', 'role' => 'background'],
        ];
    }

    public function saveBrandKit(Request $request)
    {
        $tenant = tenant();
        $colors = $request->input('colors', []);
        if (!is_array($colors)) $colors = [];

        $clean = [];
        foreach (array_slice($colors, 0, self::BRAND_KIT_MAX) as $c) {
            if (!is_array($c)) continue;
            $value = trim((string) ($c['value'] ?? ''));
            if ($value === '') continue;
            $name = trim((string) ($c['name'] ?? ''));
            $clean[] = [
                'name'  => $name !== '' ? mb_substr($name, 0, 40) : 'Color',
                'value' => mb_substr($value, 0, 32),
                'role'  => mb_substr(trim((string) ($c['role'] ?? '')), 0, 40),
            ];
        }

        $settings = $tenant->settings ?? [];
        $settings['brand_kit'] = $clean;
        $tenant->settings = $settings;
        $tenant->save();

        return response()->json(['ok' => true, 'colors' => $clean]);
    }

    private function seedDefaultSections(TenantPage $page): void
    {
        $types = ['nav', 'hero', 'services', 'cta_banner', 'footer'];
        foreach ($types as $i => $type) {
            TenantPageSection::create([
                'page_id' => $page->id, 'tenant_id' => $page->tenant_id,
                'section_type' => $type, 'content' => self::DEFAULTS[$type],
                'padding' => 'normal', 'is_visible' => true, 'sort_order' => $i,
            ]);
        }
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /** human label for a section, for the history list. */
    private function sectionLabel(TenantPage $page, $sectionId): string
    {
        if (! $sectionId) {
            return 'a section';
        }

        $section = TenantPageSection::where('page_id', $page->id)
            ->where('id', $sectionId)->first();

        if (! $section) {
            return 'a section';
        }

        return ucwords(str_replace('_', ' ', $section->section_type));
    }
}
