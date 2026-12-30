<?php
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * @since      1.0.0
 * @package    Open_Accessibility
 */

class Open_Accessibility {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Open_Accessibility_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		$this->load_dependencies();
		Open_Accessibility_DB::init();
		Open_Accessibility_Scanner::init();
		Open_Accessibility_Schedule::init();
		Open_Accessibility_Digest::init();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Open_Accessibility_Loader. Orchestrates the hooks of the plugin.
	 * - Open_Accessibility_i18n. Defines internationalization functionality.
	 * - Open_Accessibility_Admin. Defines all hooks for the admin area.
	 * - Open_Accessibility_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function load_dependencies() {
		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-loader.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'admin/class-open-accessibility-admin.php';
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'admin/class-open-accessibility-report.php';
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'admin/class-open-accessibility-export.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'public/class-open-accessibility-public.php';

		/**
		 * Core utilities and helpers
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-utils.php';

		/**
		 * Content audit rules. Used by the block editor panel and, later, the
		 * site report, so it is loaded with the rest of the plugin.
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-audit.php';

		/**
		 * Site report scanning and storage
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-scanner.php';
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-history.php';
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-schedule.php';
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-digest.php';

		/**
		 * Accessibility statement generation.
		 *
		 * Loaded here rather than lazily by its callers: the class also hooks
		 * post deletion to clear the stored statement URL, and a hook needs the
		 * class to exist whether or not anyone is generating a statement.
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-statement-generator.php';

		/**
		 * Database functionality
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/database/class-open-accessibility-db.php';

		/**
		 * AJAX handlers
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/ajax/class-open-accessibility-ajax.php';

		/**
		 * The class responsible for the shortcode.
		 */
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'includes/class-open-accessibility-shortcode.php';

		$this->loader = new Open_Accessibility_Loader();
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Since WordPress 4.6+, translations are automatically loaded for plugins
	 * hosted on WordPress.org. This method is kept for backward compatibility
	 * with older WordPress versions.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale() {
		// WordPress 4.6+ automatically loads translations for plugins hosted on WordPress.org
		// No action needed here
	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {
		$plugin_admin = new Open_Accessibility_Admin();

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_options_page' );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_settings' );
		$this->loader->add_action( 'enqueue_block_editor_assets', $plugin_admin, 'enqueue_block_editor_assets' );

		$this->loader->add_action( 'admin_post_open_accessibility_setup', $plugin_admin, 'save_setup' );
		Open_Accessibility_Report::init();
		require_once OPEN_ACCESSIBILITY_PLUGIN_DIR . 'admin/class-open-accessibility-review.php';
		add_action( 'admin_post_open_accessibility_review', array( 'Open_Accessibility_Review', 'save' ) );
		add_action( 'admin_post_open_accessibility_export', array( 'Open_Accessibility_Export', 'download' ) );

		// The statement page's URL is stored in the options, so it has to be
		// cleared when that page goes.
		$this->loader->add_action(
			'before_delete_post',
			'Open_Accessibility_Statement_Generator',
			'clear_statement_url_on_delete'
		);
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function define_public_hooks() {
		$plugin_public = new Open_Accessibility_Public();

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_styles' );
		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts' );
		$this->loader->add_action( 'wp_footer', $plugin_public, 'render_accessibility_widget' );
		$this->loader->add_action( 'wp_head', $plugin_public, 'add_skip_to_content_link' );
		$this->loader->add_action( 'init', 'Open_Accessibility_Shortcode', 'init' );
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 */
	public function run() {
		$this->loader->run();
	}
}
