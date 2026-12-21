<?php
/**
 * 測試用 WordPress 函式替身
 * 只實作 trait 與 PUC GitHubApi 會用到的部分，狀態放在 WpStub 以便每個測試重置
 */

// phpcs:ignoreFile

final class WpStub {
	/** @var array<string, array<int, array<int, array{0: callable, 1: int}>>> */
	public static array $filters = [];
	/** @var array<string, mixed> */
	public static array $options = [];
	/** @var string[] */
	public static array $current_filter = [];
	/** @var callable|null 模擬 wp_remote_get 的回應：fn(string $url, array $args): array|WP_Error */
	public static $http_handler = null;
	/** @var string[] 已發出的 HTTP 請求 URL */
	public static array $requests = [];

	public static function reset(): void {
		self::$filters        = [];
		self::$options        = [];
		self::$current_filter = [];
		self::$http_handler   = null;
		self::$requests       = [];
	}
}

class WP_Error {
	/** @var array<string, string[]> */
	public array $errors = [];
	public function __construct( string $code = '', string $message = '' ) {
		if ('' !== $code) {
			$this->errors[ $code ] = [ $message ];
		}
	}
	public function get_error_code(): string {
		$codes = array_keys($this->errors);
		return (string) ( $codes[0] ?? '' );
	}
	public function get_error_message(): string {
		$code = $this->get_error_code();
		return $this->errors[ $code ][0] ?? '';
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	WpStub::$filters[ $hook ][ $priority ][] = [ $callback, $accepted_args ];
	return true;
}

function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_filter($hook, $callback, $priority, $accepted_args);
}

function has_filter( string $hook ): bool {
	return !empty(WpStub::$filters[ $hook ]);
}

function remove_action( string $hook, $callback, int $priority = 10 ): bool {
	if (!isset(WpStub::$filters[ $hook ][ $priority ])) {
		return false;
	}
	foreach (WpStub::$filters[ $hook ][ $priority ] as $i => $item) {
		if ($item[0] === $callback) {
			unset(WpStub::$filters[ $hook ][ $priority ][ $i ]);
		}
	}
	return true;
}

function remove_filter( string $hook, $callback, int $priority = 10 ): bool {
	return remove_action($hook, $callback, $priority);
}

function apply_filters( string $hook, $value, ...$args ) {
	if (empty(WpStub::$filters[ $hook ])) {
		return $value;
	}
	WpStub::$current_filter[] = $hook;
	$by_priority              = WpStub::$filters[ $hook ];
	ksort($by_priority);
	foreach ($by_priority as $callbacks) {
		foreach ($callbacks as [ $callback, $accepted ]) {
			$value = call_user_func_array($callback, array_slice(array_merge([ $value ], $args), 0, $accepted));
		}
	}
	array_pop(WpStub::$current_filter);
	return $value;
}

function do_action( string $hook, ...$args ): void {
	if (empty(WpStub::$filters[ $hook ])) {
		return;
	}
	WpStub::$current_filter[] = $hook;
	$by_priority              = WpStub::$filters[ $hook ];
	ksort($by_priority);
	foreach ($by_priority as $callbacks) {
		foreach ($callbacks as [ $callback, $accepted ]) {
			call_user_func_array($callback, array_slice($args, 0, $accepted));
		}
	}
	array_pop(WpStub::$current_filter);
}

function current_filter() {
	$last = end(WpStub::$current_filter);
	return false === $last ? false : $last;
}

function doing_action( ?string $hook = null ): bool {
	if (null === $hook) {
		return !empty(WpStub::$current_filter);
	}
	return in_array($hook, WpStub::$current_filter, true);
}

function get_site_option( string $name, $default = false ) {
	return array_key_exists($name, WpStub::$options) ? WpStub::$options[ $name ] : $default;
}

function update_site_option( string $name, $value ): bool {
	WpStub::$options[ $name ] = $value;
	return true;
}

function delete_site_option( string $name ): bool {
	unset(WpStub::$options[ $name ]);
	return true;
}

function trailingslashit( string $value ): string {
	return rtrim($value, '/\\') . '/';
}

function untrailingslashit( string $value ): string {
	return rtrim($value, '/\\');
}

function wp_normalize_path( string $path ): string {
	return str_replace('\\', '/', $path);
}

function plugin_basename( string $file ): string {
	$file = wp_normalize_path($file);
	$dir  = trailingslashit(wp_normalize_path(WP_PLUGIN_DIR));
	return str_starts_with($file, $dir) ? substr($file, strlen($dir)) : basename($file);
}

function get_plugin_data( string $file, bool $markup = true, bool $translate = true ): array {
	$content = (string) file_get_contents($file, false, null, 0, 8192);
	$name    = preg_match('/^[ \t\/*#@]*Plugin Name:(.*)$/mi', $content, $m) ? trim($m[1]) : '';
	$version = preg_match('/^[ \t\/*#@]*Version:(.*)$/mi', $content, $m) ? trim($m[1]) : '';
	return [
		'Name'    => $name,
		'Version' => $version,
	];
}

function is_plugin_active( string $plugin ): bool {
	return in_array($plugin, (array) ( WpStub::$options['active_plugins'] ?? [] ), true);
}

function is_plugin_active_for_network( string $plugin ): bool {
	return false;
}

function is_multisite(): bool {
	return false;
}

function deactivate_plugins( $plugins, bool $silent = false ): void {
	WpStub::$options['active_plugins'] = array_values(array_diff((array) ( WpStub::$options['active_plugins'] ?? [] ), (array) $plugins));
}

function activate_plugin( string $plugin, string $redirect = '', bool $network_wide = false, bool $silent = false ) {
	$active = (array) ( WpStub::$options['active_plugins'] ?? [] );
	if (!in_array($plugin, $active, true)) {
		$active[] = $plugin;
	}
	WpStub::$options['active_plugins'] = $active;
	return null;
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url($url, $component);
}

function wp_doing_cron(): bool {
	return false;
}

function wp_remote_get( string $url, array $args = [] ) {
	WpStub::$requests[] = $url;
	if (null === WpStub::$http_handler) {
		return new WP_Error('http_request_failed', 'no handler');
	}
	return call_user_func(WpStub::$http_handler, $url, $args);
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array($response) ? ( $response['response']['code'] ?? '' ) : '';
}

function wp_remote_retrieve_body( $response ): string {
	return is_array($response) ? (string) ( $response['body'] ?? '' ) : '';
}

function add_query_arg( ...$args ) {
	// add_query_arg( array $params, string $url )
	[$params, $url] = $args;
	$sep            = str_contains($url, '?') ? '&' : '?';
	return $params ? $url . $sep . http_build_query($params) : $url;
}

function esc_url_raw( string $url ): string {
	return $url;
}
