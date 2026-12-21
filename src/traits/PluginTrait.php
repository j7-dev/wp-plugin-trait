<?php
/**
 * Plugin trait
 *
 * @package J7\WpUtils
 */

namespace J7\WpUtils\Traits;

if (trait_exists('PluginTrait')) {
	return;
}

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

trait PluginTrait {


	/** @var string App Name */
	public static $app_name = '';

	/** @var string Kebab Name */
	public static $kebab = '';

	/** @var string Snake Name */
	public static $snake = '';

	/** @var 'local'|'development'|'staging'|'production' Env Name */
	public static $env = 'production';

	/** @var string Github Repo URL */
	public static $github_repo = '';

	/** @var string Plugin Update Checker Personal Access Token */
	public static $puc_pat;

	/** @var string Plugin Directory */
	public static $dir;

	/** @var string Plugin URL */
	public static $url;

	/** @var string Plugin Version */
	public static $version;

	/** @var string Plugin Capability */
	public static $capability = 'manage_options';

	/** @var bool|string Need LC */
	public static $need_lc = true;

	/** @var int Plugin Menu Position */
	public static $submenu_position = 10;

	/** @var bool Hide Submenu */
	public static $hide_submenu = false;

	/** @var callable Submenu Callback */
	public static $submenu_callback = '';

	/** @var string Template Path */
	public static $template_path = '/inc';

	/** @var array Template Page Names */
	public static $template_page_names = [ '404' ];
	/** @var array Callback after check required plugins */
	protected static $callback;
	/** @var array Callback Args */
	protected static $callback_args = [];
	/** @var string Plugin Entry File */
	protected static $plugin_entry_path;
	/** @var array<handle: string, strategy:string> 要使用 type="module" 的 script handle */
	private static $module_handles = [];
	/** @var array Required plugins */
	public $required_plugins = [
		// array(
		// 'name'     => 'WooCommerce',
		// 'slug'     => 'woocommerce',
		// 'required' => true,
		// 'version'  => '7.6.0',
		// ),
		// array(
		// 'name'     => 'WP Toolkit',
		// 'slug'     => 'wp-toolkit',
		// 'source'   => 'https://github.com/j7-dev/wp-toolkit/releases/latest/download/wp-toolkit.zip',
		// 'required' => true,
		// ),
	];

	/**
	 * Add LC menu
	 */
	final public static function add_lc_menu(): void {
		if (self::$hide_submenu) {
			return;
		}

		$instance         = \J7_Required_Plugins::get_instance(self::$kebab);
		$is_j7rp_complete = $instance->is_j7rp_complete();

		if (!$is_j7rp_complete) {
			return;
		}

		$ia = true;
		if (class_exists('\J7\Powerhouse\LC')) {
			$ia = \J7\Powerhouse\LC::ia(self::$kebab);
		}

		\add_submenu_page(
			'powerhouse',
			self::$app_name,
			self::$app_name,
			self::$capability,
			self::$kebab,
			( true === self::$need_lc && !$ia ) ? [ __CLASS__, 'redirect' ] : self::$submenu_callback,
			self::$submenu_position
		);
	}

	/**
	 * Redirect to the admin page.
	 *
	 * @return void
	 */
	final public static function redirect(): void {
		if (!class_exists('\J7\Powerhouse\Bootstrap')) {
			return;
		}
		// @phpstan-ignore-next-line
		\wp_redirect(\admin_url('admin.php?page=' . \J7\Powerhouse\Bootstrap::LC_MENU_SLUG));
		exit;
	}

	/**
	 * 從指定的模板路徑讀取模板文件並渲染數據
	 *
	 * @deprecated 0.2.6 以後，改用 load_template
	 * @param string $name 指定路徑裡面的文件名
	 * @param mixed  $args 要渲染到模板中的數據
	 * @param bool   $output 是否輸出
	 * @param bool   $load_once 是否只載入一次
	 *
	 * @return ?string
	 * @throws \Exception 如果模板文件不存在.
	 */
	final public static function get(
		string $name,
		mixed $args = null,
		?bool $output = true,
		?bool $load_once = false,
	): ?string {
		return self::load_template($name, $args, $output, $load_once);
	}

	/**
	 * 從指定的模板路徑讀取模板文件並渲染數據
	 *
	 * @param string $name 指定路徑裡面的文件名
	 * @param mixed  $args 要渲染到模板中的數據
	 * @param bool   $output 是否輸出
	 * @param bool   $load_once 是否只載入一次
	 *
	 * @return ?string
	 * @throws \Exception 如果模板文件不存在.
	 */
	final public static function load_template(
		string $name,
		mixed $args = null,
		?bool $output = true,
		?bool $load_once = false,
	): ?string {
		$result = self::safe_load_template($name, $args, $output, $load_once);
		if (' ' === $result) {
			throw new \Exception("模板文件 {$name} 不存在");
		}

		return $result;
	}

	/**
	 * 從指定的模板路徑讀取模板文件並渲染數據
	 *
	 * @param string $name 指定路徑裡面的文件名
	 * @param mixed  $args 要渲染到模板中的數據
	 * @param bool   $echo 是否輸出
	 * @param bool   $load_once 是否只載入一次
	 *
	 * @return string|false|null
	 * @throws \Exception 如果模板文件不存在.
	 */
	final public static function safe_load_template(
		string $name,
		mixed $args = null,
		?bool $echo = true,
		?bool $load_once = false,
	): string|false|null {

		// 如果 $name 是以 page name 開頭的，那就去 page folder 裡面找
		$is_page = false;
		foreach (self::$template_page_names as $page_name) {
			if (str_starts_with($name, $page_name)) {
				$is_page = true;
				break;
			}
		}

		$folder = $is_page ? 'pages' : 'components';

		$template_path = self::$dir . self::$template_path . "/templates/{$folder}/{$name}";

		// 檢查模板文件是否存在
		if (file_exists("{$template_path}.php")) {
			if ($echo) {
				\load_template("{$template_path}.php", $load_once, $args);

				return null;
			}
			ob_start();
			\load_template("{$template_path}.php", $load_once, $args);

			return ob_get_clean();
		} elseif (file_exists("{$template_path}/index.php")) {
			if ($echo) {
				\load_template("{$template_path}/index.php", $load_once, $args);

				return null;
			}
			ob_start();
			\load_template("{$template_path}/index.php", $load_once, $args);

			return ob_get_clean();
		}

		return ' ';
	}

	/**
	 * 從指定的模板路徑讀取模板文件並渲染數據
		 *
	 * @deprecated 0.2.6 以後，改用 safe_load_template
	 * @param string $name 指定路徑裡面的文件名
	 * @param mixed  $args 要渲染到模板中的數據
	 * @param bool   $echo 是否輸出
	 * @param bool   $load_once 是否只載入一次
	 *
	 * @return string|false|null
	 * @throws \Exception 如果模板文件不存在.
	 */
	final public static function safe_get(
		string $name,
		mixed $args = null,
		?bool $echo = true,
		?bool $load_once = false,
	): string|false|null {
		return self::safe_load_template($name, $args, $echo, $load_once);
	}

	/**
	 * Add type="module" attribute to script tag
	 *
	 * @param string $tag The script tag.
	 * @param string $handle The script handle.
	 * @param string $src The script src.
	 * @return string
	 */
	final public static function add_type_attribute( $tag, $handle, $src ) {
		if (!in_array($handle, array_keys(self::$module_handles))) {
			return $tag;
		}
		// change the script tag by adding type="module" and return it.
		$tag = sprintf(
		/*html*/'<script type="module" src="%1$s" %2$s></script>', // phpcs:ignore
			\esc_url($src),
			self::$module_handles[ $handle ]
		);
		return $tag;
	}

	/**
	 * 取得設定
	 *
	 * @deprecated 0.2.6 以後，改用 DTO
	 * @param string|null $key 設定 key
	 * @param string|null $default 預設值
	 * @return string|array
	 */
	final public static function get_settings( ?string $key = null, ?string $default = null ): string|array {
		$settings = \get_option(self::$snake . '_settings', []);
		if (!\is_array($settings)) {
			$settings = [];
		}
		if (!$key) {
			return $settings;
		}

		return $settings[ $key ] ?? $default;
	}

	/**
	 * Init
	 * Set the app_name, github_repo, callback, callback_args
	 *
	 * @param array{
	 * app_name: string,
	 * github_repo: string,
	 * callback: callable,
	 * callback_args?: array<mixed>,
	 * lc?: boolean|string,
	 * template_path?: string,
	 * template_page_names?: array<string>,
	 * capability?: string,
	 * submenu_position?: int,
	 * hide_submenu?: boolean,
	 * submenu_callback?: callable,
	 * } $args The arguments.
	 *
	 * @return void
	 * @example set_const( array( 'app_name' => 'My App', 'github_repo' => '', 'callback' => array($this, 'func') ) );
	 */
	final public function init( array $args ): void {
		$priority = $args['priority'] ?? 10;
		$this->set_const($args);

		\register_activation_hook(self::$plugin_entry_path, [ $this, 'activate' ]);
		\register_deactivation_hook(self::$plugin_entry_path, [ $this, 'deactivate' ]);
		\add_action('plugins_loaded', fn() => $this->check_required_plugins($args), $priority);
		\add_filter('script_loader_tag', [ $this, 'add_type_attribute' ], 10, 3);
		\add_action('init', [ $this, 'load_textdomain' ]);

		$this->register_required_plugins();
		$this->set_puc_pat();
		$this->plugin_update_checker();
	}

	/**
 * Set const
 * Set the app_name, github_repo
 *
 * @param array $args The arguments.
 *
 * @return void
 * @example set_const( array( 'app_name' => 'My App', 'github_repo' => '' ) );
 */
	final public function set_const( array $args ): void {
		self::$app_name      = $args['app_name'];
		self::$kebab         = strtolower(str_replace([ ' ', '_' ], '-', $args['app_name']));
		self::$snake         = strtolower(str_replace([ ' ', '-' ], '_', $args['app_name']));
		self::$env           = $args['env'] ?? \wp_get_environment_type();
		self::$github_repo   = $args['github_repo'];
		self::$callback      = $args['callback'];
		self::$callback_args = $args['callback_args'] ?? [];
		if (isset($args['template_path'])) {
			self::$template_path = $args['template_path'];
		}
		if (isset($args['template_page_names'])) {
			self::$template_page_names = $args['template_page_names'];
		}

		$reflector               = new \ReflectionClass(get_called_class());
		self::$plugin_entry_path = $reflector?->getFileName();

		self::$dir = \untrailingslashit(\wp_normalize_path(\plugin_dir_path(self::$plugin_entry_path)));
		self::$url = \untrailingslashit(\plugin_dir_url(self::$plugin_entry_path));
		if (!\function_exists('get_plugin_data')) {
			require_once \ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin_data            = \get_plugin_data(self::$plugin_entry_path, true, false);
		self::$version          = $plugin_data['Version'];
		self::$capability       = $args['capability'] ?? 'manage_options';
		self::$submenu_position = $args['submenu_position'] ?? 10;
		self::$hide_submenu     = $args['hide_submenu'] ?? false;
		self::$submenu_callback = $args['submenu_callback'] ?? '';
	}

	/**
	 * Check required plugins
	 *
	 * @return void
	 */
	final public function check_required_plugins( array $args ): void {
		$this->set_lc($args);

		$instance         = \J7_Required_Plugins::get_instance(self::$kebab);
		$is_j7rp_complete = $instance->is_j7rp_complete();

		if (!$is_j7rp_complete) {
			return;
		}
		if (!is_callable(self::$callback)) {
			return;
		}

		$ia = true;
		if (class_exists('\J7\Powerhouse\LC')) {
			$ia = \J7\Powerhouse\LC::ia(self::$kebab);
		}

		if (true !== self::$need_lc || $ia) {
			call_user_func_array(self::$callback, self::$callback_args);
		}
	}

	/**
	 * Set LC
	 *
	 * @param array $args The arguments.
	 *
	 * @return void
	 */
	final public function set_lc( array $args ): void {
		if (isset($args['lc'])) {
			$fa            = in_array($args['lc'], [ 'ZmFsc2', false ], true);
			$in            = in_array($args['lc'], [ 'c2tpcA', 'skip' ], true);
			self::$need_lc = $in ? $args['lc'] : !$fa;
		} else {
			self::$need_lc = \class_exists('\J7\Powerhouse\LC');
		}

		// 判斷網域
		$allowed_domains = $this->get_allowed_domains();
		$site_url        = \site_url();
		foreach ($allowed_domains as $domain) {
			if (strpos($site_url, $domain) !== false) {
				self::$need_lc = false;
				break;
			}
		}

		\add_action('admin_menu', [ __CLASS__, 'add_lc_menu' ], 20);

		// TODO 之後可以改成 !\class_exists('\J7\Powerhouse')
		if (false ===self::$need_lc || !\class_exists('\J7\Powerhouse\LC')) {
			return;
		}

		\add_filter(
			'powerhouse_product_infos',
			function ( $product_infos ) {
				return $product_infos + [
					self::$kebab => [
						'name' => self::$app_name,
						'link' => $args['link'] ?? '',
					],
				];
			}
		);
	}

	/**
	 * @return array<string> 取得允許的域名清單
	 * @throws \Exception 如果無法獲取允許的域名清單
	 *  */
	private function get_allowed_domains(): array {
		$allowed_domains = \get_transient('allowed_domains');
		try {
			if ($allowed_domains !== false) {
				return $allowed_domains;
			}

			$response = \wp_remote_get(
				'https://cloud.luke.cafe/wp-json/power-partner-server/allow_domains',
				[
					'timeout' => 60,
				]
				);

			if (\is_wp_error($response)) {
				throw new \Exception('Failed to fetch allowed domains');
			}

			$body        = \wp_remote_retrieve_body($response);
			$domain_list = \json_decode($body, true);

			if (!\is_array($domain_list) || !$domain_list) {
				throw new \Exception('domain_list is not array or domain_list is empty');
			}

			$allowed_domains = \is_array($domain_list) ? $domain_list : [];
		} catch (\Throwable $th) {
			// 出錯就給預設值
			$allowed_domains = [
				'wp-mak.ing',
				'instawp.co',
				'instawp.xyz',
				'wpsite.pro',
				'wpsite2.pro',
				'site-now.app',
			];
		}
		\set_transient('allowed_domains', $allowed_domains, 14 * \DAY_IN_SECONDS);
		return $allowed_domains;
	}

	/**
	 * Register required plugins
	 *
	 * @return void
	 */
	final public function register_required_plugins(): void
    { // phpcs:ignore
        // phpcs:disable
        $config = array(
            'id' => self::$kebab, // Unique ID for hashing notices for multiple instances of TGMPA.
            'default_path' => '', // Default absolute path to bundled plugins.
            'menu' => 'tgmpa-install-plugins', // Menu slug.
            'parent_slug' => 'plugins.php', // Parent menu slug.
            'capability' => 'manage_options', // Capability needed to view plugin install page, should be a capability associated with the parent menu used.
            'has_notices' => true, // Show admin notices or not.
            'dismissable' => false, // If false, a user cannot dismiss the nag message.
            'dismiss_msg' => \__('這個訊息將在依賴套件被安裝並啟用後消失。' . self::$app_name . ' 沒有這些依賴套件的情況下將無法運作！', 'wp_react_plugin'), // If 'dismissable' is false, this message will be output at top of nag.
            'is_automatic' => true, // Automatically activate plugins after installation or not.
            'message' => '', // Message to output right before the plugins table.
            'strings' => array(
                'page_title' => \__('安裝依賴套件', 'wp_react_plugin'),
                'menu_title' => \__('安裝依賴套件', 'wp_react_plugin'),
                'installing' => \__('安裝套件: %s', 'wp_react_plugin'), // translators: %s: plugin name.
                'updating' => \__('更新套件: %s', 'wp_react_plugin'), // translators: %s: plugin name.
                'oops' => \__('OOPS! plugin API 出錯了', 'wp_react_plugin'),
                'notice_can_install_required' => \_n_noop(
                // translators: 1: plugin name(s).
                    self::$app_name . ' 依賴套件: %1$s.',
                    self::$app_name . ' 依賴套件: %1$s.',
                    'wp_react_plugin'
                ),
                'notice_can_install_recommended' => \_n_noop(
                // translators: 1: plugin name(s).
                    self::$app_name . ' 推薦套件: %1$s.',
                    self::$app_name . ' 推薦套件: %1$s.',
                    'wp_react_plugin'
                ),
                'notice_ask_to_update' => \_n_noop(
                // translators: 1: plugin name(s).
                    '以下套件需要更新到最新版本來兼容 ' . self::$app_name . ': %1$s.',
                    '以下套件需要更新到最新版本來兼容 ' . self::$app_name . ': %1$s.',
                    'wp_react_plugin'
                ),
                'notice_ask_to_update_maybe' => \_n_noop(
                // translators: 1: plugin name(s).
                    '以下套件有更新: %1$s.',
                    '以下套件有更新: %1$s.',
                    'wp_react_plugin'
                ),
                'notice_can_activate_required' => \_n_noop(
                // translators: 1: plugin name(s).
                    '以下依賴套件目前為停用狀態: %1$s.',
                    '以下依賴套件目前為停用狀態: %1$s.',
                    'wp_react_plugin'
                ),
                'notice_can_activate_recommended' => \_n_noop(
                // translators: 1: plugin name(s).
                    '以下推薦套件目前為停用狀態: %1$s.',
                    '以下推薦套件目前為停用狀態: %1$s.',
                    'wp_react_plugin'
                ),
                'install_link' => \_n_noop(
                    '安裝套件',
                    '安裝套件',
                    'wp_react_plugin'
                ),
                'update_link' => \_n_noop(
                    '更新套件',
                    '更新套件',
                    'wp_react_plugin'
                ),
                'activate_link' => \_n_noop(
                    '啟用套件',
                    '啟用套件',
                    'wp_react_plugin'
                ),
                'return' => \__('回到安裝依賴套件', 'wp_react_plugin'),
                'plugin_activated' => \__('套件啟用成功', 'wp_react_plugin'),
                'activated_successfully' => \__('以下套件已成功啟用:', 'wp_react_plugin'),
                // translators: 1: plugin name.
                'plugin_already_active' => \__('沒有執行任何動作 %1$s 已啟用', 'wp_react_plugin'),
                // translators: 1: plugin name.
                'plugin_needs_higher_version' => \__(self::$app_name . ' 未啟用。' . self::$app_name . ' 需要新版本的 %s 。請更新套件。', 'wp_react_plugin'),
                // translators: 1: dashboard link.
                'complete' => \__('所有套件已成功安裝跟啟用 %1$s', 'wp_react_plugin'),
                'dismiss' => \__('關閉通知', 'wp_react_plugin'),
                'notice_cannot_install_activate' => \__('有一個或以上的依賴/推薦套件需要安裝/更新/啟用', 'wp_react_plugin'),
                'contact_admin' => \__('請聯繫網站管理員', 'wp_react_plugin'),

                'nag_type' => 'error', // Determines admin notice type - can only be one of the typical WP notice classes, such as 'updated', 'update-nag', 'notice-warning', 'notice-info' or 'error'. Some of which may not work as expected in older WP versions.
            ),
        );

        \j7rp($this->required_plugins, $config);
    }

    /**
     * Set Plugin Update Checker Personal Access Token
     *
     * @return void
     */
    public static function set_puc_pat(): void
    {
        $puc_pat_file = self::$dir . '/.puc_pat';
        if (\file_exists($puc_pat_file)) {
            $contents      = \file_get_contents($puc_pat_file);
            self::$puc_pat = self::parse_puc_pat(\is_string($contents) ? $contents : '');
        }
    }

    /**
     * 解析 .puc_pat 內容，同時支援 base64 編碼與原始 token 兩種格式
     *
     * 0.2.10 以前直接讀原始 token，0.2.11 起改成 base64 解碼；
     * 但有些外掛（例如 power-partner-server）打包時仍放原始 token，
     * 而 Powerhouse 的 loader 會讓所有外掛共用最新版 trait，
     * 原始 token 被 base64 解碼後變成亂碼，私有 repo 就永遠收不到更新。
     *
     * @param string $contents .puc_pat 檔案內容
     * @return string token，無法辨識時回傳空字串
     */
    final public static function parse_puc_pat( string $contents ): string {
        $contents = \trim($contents);
        if ('' === $contents) {
            return '';
        }

        // 原始 token：GitHub 新格式（ghp_ / github_pat_ 等）或舊式 40 碼 hex
        if (self::looks_like_github_token($contents)) {
            return $contents;
        }

        $decoded = \base64_decode($contents, true);
        if (false === $decoded) {
            return '';
        }
        $decoded = \trim($decoded);

        // 解碼結果必須是可放進 HTTP header 的可見 ASCII，否則視為無效
        if ('' === $decoded || !\preg_match('/^[\x21-\x7E]+$/', $decoded)) {
            return '';
        }
        return $decoded;
    }

    /**
     * 是否為原始的 GitHub token
     *
     * @param string $value 字串
     * @return bool
     */
    final public static function looks_like_github_token( string $value ): bool {
        return (bool) \preg_match('/^(?:(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|[0-9a-f]{40})$/', $value);
    }

    /**
     * Plugin update checker
     * When you push a new release to GitHub, user will receive updates in wp-admin/plugins.php page
     *
     * 只接受 GitHub Release 上傳的打包 zip（含 vendor/），永遠不會退回原始碼 zipball：
     * 1. enableReleaseAssets 改成 REQUIRE_RELEASE_ASSETS，release 沒有符合的 asset 就視為沒有更新
     * 2. 偵測策略只保留 latest_release，拿掉 latest_tag / branch 的退路
     *    （GitHub API 被限流時 /releases/latest 失敗，PUC 原本會改抓 tag 的原始碼 zipball）
     * 3. 檢查失敗時做指數退避，降低匿名 GitHub API 的呼叫頻率
     * 4. upgrader_source_selection 防線：自家外掛解壓後沒有 vendor/autoload.php 就中止安裝
     *
     * @return void
     */
    public function plugin_update_checker(): void
    {
        try {
            $update_checker = PucFactory::buildUpdateChecker(
                self::$github_repo,
                self::$plugin_entry_path,
                self::$kebab,
                self::get_puc_check_period()
            );

            /** @var \Puc_v4p4_Vcs_PluginUpdateChecker $update_checker */
            $update_checker->setBranch('master');
            // if your repo is private, you need to set authentication
            if (self::$puc_pat) {
                $update_checker->setAuthentication(self::$puc_pat);
            }
            self::configure_puc_vcs_api($update_checker->getVcsApi());
            self::register_puc_guards();
        } catch (\Throwable $th) {}

        // 以下防線不依賴 PUC：快取已指向 zipball 的站、手動上傳原始碼 zip 也會被擋
        \add_filter('upgrader_pre_download', [ __CLASS__, 'guard_upgrader_pre_download' ], 10, 4);
        // repo 轉移過 owner 的私有外掛：讓 release asset 下載也帶上認證
        \add_filter('upgrader_pre_download', [ __CLASS__, 'authorize_transferred_asset_download' ], 11, 4);
        \add_filter('upgrader_pre_install', [ __CLASS__, 'remember_active_before_upgrade' ], 9, 2);
        \add_filter('upgrader_source_selection', [ __CLASS__, 'guard_upgrader_source_selection' ], 20, 4);
    }

	/**
	 * 設定 PUC 的 VCS API：只接受符合檔名的 release asset
	 * release 找到了但沒有符合的 asset 時視為沒有更新，不會改用 release 的原始碼 zipball
	 *
	 * @param object $vcs_api PUC 的 Vcs\Api（GitHubApi）
	 * @return void
	 */
	final public static function configure_puc_vcs_api( object $vcs_api ): void {
		if (!\method_exists($vcs_api, 'enableReleaseAssets')) {
			return;
		}
		// 2 = Api::REQUIRE_RELEASE_ASSETS（各 PUC v5 子版本數值相同，用字面值避免綁定特定子版本的類別）
		$vcs_api->enableReleaseAssets(self::get_release_asset_regex(), 2);
	}

	/**
	 * 註冊 PUC 相關的 hooks：限定偵測策略、檢查頻率、失敗退避
	 *
	 * @return void
	 */
	final public static function register_puc_guards(): void {
		\add_filter('puc_vcs_update_detection_strategies-' . self::$kebab, [ __CLASS__, 'filter_update_detection_strategies' ], PHP_INT_MAX);
		\add_filter('puc_check_now-' . self::$kebab, [ __CLASS__, 'filter_puc_check_now' ], 10, 3);
		\add_action('puc_api_error', [ __CLASS__, 'record_puc_api_error' ], 10, 4);
		\add_filter('puc_request_info_result-' . self::$kebab, [ __CLASS__, 'record_puc_check_success' ], PHP_INT_MAX, 1);
	}

	/**
	 * 取得 PUC 的定期檢查間隔（小時）
	 * 原本 PUC 預設 12 小時，拉長到 24 小時以降低匿名 GitHub API 的呼叫量
	 *
	 * @return int
	 */
	final public static function get_puc_check_period(): int {
		$period = \apply_filters(self::$snake . '_puc_check_period', 24);
		return \is_numeric($period) ? max(1, (int) $period) : 24;
	}

	/**
	 * 取得 release asset 的檔名 regex
	 * 預設只接受 `{kebab}.zip`，例如 power-course.zip，
	 * 不會誤選 `power-checkout-1.6.6.zip` 這類帶版本號的附件
	 *
	 * @return string
	 */
	final public static function get_release_asset_regex(): string {
		$default = '/^' . preg_quote(self::$kebab, '/') . '\.zip$/i';
		$regex   = \apply_filters(self::$snake . '_release_asset_regex', $default);
		return \is_string($regex) && '' !== $regex ? $regex : $default;
	}

	/**
	 * 只保留 latest_release 偵測策略
	 * 拿掉 latest_tag / branch：這兩條路都只能拿到 GitHub 自動產生的原始碼 zipball（沒有 vendor/）
	 *
	 * @param mixed $strategies PUC 的偵測策略 [ strategy_name => callable ]
	 * @return array<string, callable>
	 */
	final public static function filter_update_detection_strategies( $strategies ): array {
		if (!\is_array($strategies) || !isset($strategies['latest_release']) || !\is_callable($strategies['latest_release'])) {
			return [];
		}
		return [
			'latest_release' => $strategies['latest_release'],
		];
	}

	/**
	 * 取得目前的退避狀態
	 *
	 * @return array{failures: int, until: int}
	 */
	final public static function get_puc_backoff(): array {
		$state = \get_site_option(self::$snake . '_puc_backoff', []);
		if (!\is_array($state)) {
			$state = [];
		}
		return [
			'failures' => isset($state['failures']) && \is_numeric($state['failures']) ? (int) $state['failures'] : 0,
			'until'    => isset($state['until']) && \is_numeric($state['until']) ? (int) $state['until'] : 0,
		];
	}

	/**
	 * 決定這次是否要檢查更新
	 * 1. 還在退避期間 → 不檢查
	 * 2. 外掛列表頁 / update.php 原本每小時就會打一次 GitHub API，改成至少間隔 6 小時
	 *
	 * @param mixed $should_check PUC 原本的判斷
	 * @param mixed $last_check 上次檢查的 timestamp
	 * @param mixed $check_period 設定的檢查間隔（小時）
	 * @return bool
	 */
	final public static function filter_puc_check_now( $should_check, $last_check = 0, $check_period = 0 ): bool {
		if (!$should_check) {
			return false;
		}

		$backoff = self::get_puc_backoff();
		if ($backoff['until'] > time()) {
			return false;
		}

		$min_interval = 6 * \HOUR_IN_SECONDS;
		$last_check   = \is_numeric($last_check) ? (int) $last_check : 0;
		$is_admin_page_check = \doing_action('load-plugins.php') || \doing_action('load-update.php');
		if ($is_admin_page_check && ( time() - $last_check ) < $min_interval) {
			return false;
		}

		return true;
	}

	/**
	 * PUC 找不到可用的更新來源（API 失敗、被限流、release 沒有符合的 asset）時記錄失敗並退避
	 * 失敗只會讓 PUC 把狀態設成「沒有更新」，不會退回任何其他下載來源
	 * 退避時間：1h、2h、4h…最多 24h
	 *
	 * @param mixed $error PUC 傳入的 WP_Error
	 * @param mixed $response HTTP response
	 * @param mixed $url 請求的 URL
	 * @param mixed $slug PUC slug
	 * @return void
	 */
	final public static function record_puc_api_error( $error, $response = null, $url = null, $slug = null ): void {
		if ($slug !== self::$kebab || !\is_wp_error($error)) {
			return;
		}
		if (!\in_array($error->get_error_code(), [ 'puc-no-update-source', 'puc-no-plugin-version' ], true)) {
			return;
		}

		$backoff  = self::get_puc_backoff();
		$failures = $backoff['failures'] + 1;
		$delay    = (int) min(\DAY_IN_SECONDS, \HOUR_IN_SECONDS * ( 2 ** min($failures - 1, 5) ));
		\update_site_option(
			self::$snake . '_puc_backoff',
			[
				'failures' => $failures,
				'until'    => time() + $delay,
			]
		);
	}

	/**
	 * PUC 成功取得更新資訊時清除退避狀態
	 *
	 * @param mixed $info PUC PluginInfo
	 * @return mixed
	 */
	final public static function record_puc_check_success( $info ) {
		if (null !== $info && self::get_puc_backoff()['failures'] > 0) {
			\delete_site_option(self::$snake . '_puc_backoff');
		}
		return $info;
	}

	/**
	 * 更新自家外掛時，下載網址是 GitHub 原始碼壓縮檔（zipball / tarball / archive）就直接拒絕
	 * 在下載前擋下，WP 還沒停用外掛，站台完全不受影響
	 * 主要擋「PUC 快取在舊版 trait 時已經存了 zipball 網址」的站
	 *
	 * @param mixed $reply 預設 false
	 * @param mixed $package 下載網址
	 * @param mixed $upgrader WP_Upgrader
	 * @param mixed $hook_extra 額外資訊
	 * @return mixed false|\WP_Error
	 */
	final public static function guard_upgrader_pre_download( $reply, $package = '', $upgrader = null, $hook_extra = [] ) {
		if (false !== $reply || !\is_string($package) || !self::is_own_update($hook_extra)) {
			return $reply;
		}
		if (!self::is_github_source_archive_url($package)) {
			return $reply;
		}

		return new \WP_Error(
			'j7_plugin_source_archive_rejected',
			sprintf(
				/* translators: %s: plugin name */
				\__('%s 的更新來源是 GitHub 原始碼壓縮檔（不含 vendor/），已拒絕更新。請重新檢查更新，或改用 GitHub Release 附件的 zip。', 'wp-plugin-trait'),
				self::$app_name
			)
		);
	}

	/**
	 * 私有 repo 轉移過 owner 時，讓 release asset 下載帶上認證
	 *
	 * 舊版外掛的 github_repo 還是舊 owner（例如 j7-dev/wp-power-webinar），
	 * GitHub API 會轉址並回傳新 owner 的 asset 網址（zenbuapps/wp-power-webinar），
	 * 但 PUC 只會對「網址開頭是自己 github_repo」的下載加上認證，
	 * 所以偵測得到更新、下載卻永遠 404。
	 * 這裡只針對「這次自家外掛更新、repo 名稱相同、owner 不同」的那一個 asset 網址補上 header。
	 *
	 * @param bool|\WP_Error $reply      前一個 filter 的結果
	 * @param string         $package    下載網址
	 * @param mixed          $upgrader   WP_Upgrader
	 * @param array          $hook_extra 額外資訊
	 * @return bool|\WP_Error
	 */
	final public static function authorize_transferred_asset_download( $reply, $package = '', $upgrader = null, $hook_extra = [] ) {
		if (false !== $reply || !\is_string($package) || !\is_string(self::$puc_pat) || '' === self::$puc_pat) {
			return $reply;
		}
		if (!self::is_own_update($hook_extra) || !self::is_transferred_asset_url($package)) {
			return $reply;
		}

		$token = self::$puc_pat;
		\add_filter(
			'http_request_args',
			static function ( $args, $url = '' ) use ( $package, $token ) {
				if ($url !== $package || !\is_array($args)) {
					return $args;
				}
				$headers                  = isset($args['headers']) && \is_array($args['headers']) ? $args['headers'] : [];
				$headers['Accept']        = 'application/octet-stream';
				$headers['Authorization'] = 'token ' . $token;
				$args['headers']          = $headers;
				return $args;
			},
			20,
			2
		);
		// asset 會轉址到 GitHub 的檔案主機，轉址時不能把 token 帶過去
		\add_action('requests-requests.before_redirect', [ __CLASS__, 'strip_auth_header_on_redirect' ], 10, 2);

		return $reply;
	}

	/**
	 * 是不是「同名 repo、不同 owner」的 release asset API 網址
	 *
	 * @param string $url 網址
	 * @return bool
	 */
	final public static function is_transferred_asset_url( string $url ): bool {
		if (!\preg_match('#^https://api\.github\.com/repos/([^/]+)/([^/]+)/releases/assets/\d+/?$#i', $url, $asset)) {
			return false;
		}
		if (!\preg_match('#github\.com/([^/]+)/([^/]+?)(?:\.git)?/?$#i', (string) self::$github_repo, $repo)) {
			return false;
		}
		$same_name  = 0 === \strcasecmp($asset[2], $repo[2]);
		$same_owner = 0 === \strcasecmp($asset[1], $repo[1]);
		return $same_name && !$same_owner;
	}

	/**
	 * 轉址到 api.github.com 以外的主機時移除 Authorization
	 *
	 * @param string $location 轉址目標
	 * @param array  $headers  request headers
	 * @return void
	 */
	final public static function strip_auth_header_on_redirect( &$location, &$headers ): void {
		$host = \wp_parse_url((string) $location, PHP_URL_HOST);
		if ('api.github.com' === $host) {
			return;
		}
		if (\is_array($headers)) {
			unset($headers['Authorization'], $headers['authorization']);
		}
	}

	/**
	 * 判斷網址是不是 GitHub 自動產生的原始碼壓縮檔
	 * 例：api.github.com/repos/{o}/{r}/zipball/...、github.com/{o}/{r}/archive/...、codeload.github.com/...
	 * release asset（github.com/{o}/{r}/releases/download/...、api.github.com/repos/{o}/{r}/releases/assets/{id}）不算
	 *
	 * @param string $url 網址
	 * @return bool
	 */
	final public static function is_github_source_archive_url( string $url ): bool {
		if (\preg_match('#^https?://codeload\.github\.com/#i', $url)) {
			return true;
		}
		if (\preg_match('#^https?://api\.github\.com/repos/[^/]+/[^/]+/(zipball|tarball)(/|$|\?)#i', $url)) {
			return true;
		}
		return (bool) \preg_match('#^https?://github\.com/[^/]+/[^/]+/archive/#i', $url);
	}

	/**
	 * 判斷這次升級是不是更新自家外掛
	 *
	 * @param mixed $hook_extra 額外資訊
	 * @return bool
	 */
	final public static function is_own_update( $hook_extra ): bool {
		if (!self::$plugin_entry_path || !\is_array($hook_extra) || !isset($hook_extra['plugin'])) {
			return false;
		}
		return $hook_extra['plugin'] === \plugin_basename(self::$plugin_entry_path);
	}

	/** @var array{single: bool, network: bool}|null 升級前外掛的啟用狀態，source selection 擋下時用來還原 */
	private static $active_before_upgrade = null;

	/**
	 * 記錄更新前的啟用狀態
	 * WP 的單一外掛更新會在 upgrader_pre_install（priority 10）先靜默停用外掛，之後才跑 upgrader_source_selection，
	 * 所以 priority 9 先記下來，若後面被防線擋下，就把啟用狀態還原
	 *
	 * @param mixed $response 前一個 filter 的結果
	 * @param mixed $hook_extra 額外資訊
	 * @return mixed
	 */
	final public static function remember_active_before_upgrade( $response, $hook_extra = [] ) {
		if (\is_wp_error($response) || !self::is_own_update($hook_extra)) {
			return $response;
		}
		if (!\function_exists('is_plugin_active')) {
			require_once \ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$basename                    = \plugin_basename(self::$plugin_entry_path);
		self::$active_before_upgrade = [
			'single'  => \is_plugin_active($basename),
			'network' => \is_multisite() && \is_plugin_active_for_network($basename),
		];
		return $response;
	}

	/**
	 * 安裝 / 更新自家外掛時，解壓後沒有 vendor/autoload.php 就中止
	 * 擋住 GitHub 原始碼 zipball（PUC 退路、手動上傳皆同），避免外掛被換成無法載入的原始碼
	 *
	 * @param mixed $source 解壓後的來源目錄
	 * @param mixed $remote_source 解壓的上層目錄
	 * @param mixed $upgrader WP_Upgrader
	 * @param mixed $hook_extra 額外資訊
	 * @return mixed string|\WP_Error
	 */
	final public static function guard_upgrader_source_selection( $source, $remote_source = '', $upgrader = null, $hook_extra = [] ) {
		if (!\is_string($source) || '' === $source || \is_wp_error($source)) {
			return $source;
		}
		if (!self::is_own_package($source, $hook_extra)) {
			return $source;
		}
		if (\is_readable(\trailingslashit($source) . 'vendor/autoload.php')) {
			return $source;
		}

		// 擋下前把被 WP 停用的外掛恢復啟用：舊檔案還沒被刪，外掛本來就在正常執行
		if (self::is_own_update($hook_extra) && \is_array(self::$active_before_upgrade)) {
			$basename = \plugin_basename(self::$plugin_entry_path);
			if (self::$active_before_upgrade['single'] && !\is_plugin_active($basename)) {
				\activate_plugin($basename, '', self::$active_before_upgrade['network'], true);
			}
			self::$active_before_upgrade = null;
		}

		return new \WP_Error(
			'j7_plugin_package_missing_vendor',
			sprintf(
				/* translators: %s: plugin name */
				\__('%s 的安裝包缺少 vendor/autoload.php，這不是正式 release 打包的 zip（可能是 GitHub 原始碼 zipball），已中止安裝以免外掛失效。請改用 GitHub Release 附件的 zip。', 'wp-plugin-trait'),
				self::$app_name
			)
		);
	}

	/**
	 * 判斷解壓後的來源是不是這個外掛
	 * 更新時比對 hook_extra['plugin']；上傳安裝時比對主檔的 Plugin Name header
	 *
	 * @param string $source 解壓後的來源目錄
	 * @param mixed  $hook_extra 額外資訊
	 * @return bool
	 */
	final public static function is_own_package( string $source, $hook_extra = [] ): bool {
		if (!self::$plugin_entry_path) {
			return false;
		}
		$basename = \plugin_basename(self::$plugin_entry_path);
		if (\is_array($hook_extra) && isset($hook_extra['plugin'])) {
			return $hook_extra['plugin'] === $basename;
		}

		$entry = \trailingslashit($source) . basename(self::$plugin_entry_path);
		if (!\is_readable($entry)) {
			return false;
		}
		if (!\function_exists('get_plugin_data')) {
			require_once \ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$own_data     = \get_plugin_data(self::$plugin_entry_path, false, false);
		$package_data = \get_plugin_data($entry, false, false);

		return '' !== ( $own_data['Name'] ?? '' ) && ( $own_data['Name'] ?? '' ) === ( $package_data['Name'] ?? '' );
	}

	/**
	 * Add module handle
	 * @param string $handle The script handle.
	 * @param string $strategy The strategy.
	 * @return void
	 */
	public function add_module_handle( string $handle, string $strategy = 'async' ): void {
		self::$module_handles[$handle] = $strategy;
	}

	/**
	 * Load textdomain i18n
	 *
	 * Text domain must use kebab-case (dashes), per WordPress Plugin Handbook
	 * and to match the `Text Domain:` header that plugins declare in their main file.
	 * Using snake_case here would silently fail because every gettext call
	 * (`__('...', 'plugin-slug')`) targets the kebab domain registered in the header.
	 *
	 * @see https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/
	 */
	public function load_textdomain(): void {
		$plugin_rel_path = \dirname(\plugin_basename(self::$plugin_entry_path)) . '/languages';
		\load_plugin_textdomain(self::$kebab, false, $plugin_rel_path);
	}

	/**
	 * Activate
	 *
	 * @return void
	 */
	final public function activate(): void
	{
	}

	/**
	 * Deactivate
	 *
	 * @return void
	 */
	final public function deactivate(): void
	{
	}
}
