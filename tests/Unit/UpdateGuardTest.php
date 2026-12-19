<?php
/**
 * PluginTrait 自動更新防線的單元測試
 */

declare(strict_types=1);

namespace J7\WpUtilsTests\Unit;

use J7\WpUtilsTests\FakePlugin;
use PHPUnit\Framework\TestCase;
use YahnisElsts\PluginUpdateChecker\v5p3\Vcs\GitHubApi;

/**
 * 驗證：只會安裝 release asset，永遠不會拿到 GitHub 原始碼 zipball
 */
final class UpdateGuardTest extends TestCase {

	/** @var string[] 測試建立的暫存目錄 */
	private array $tmp_dirs = [];

	protected function setUp(): void {
		\WpStub::reset();
		FakePlugin::setup();
	}

	protected function tearDown(): void {
		foreach ($this->tmp_dirs as $dir) {
			$this->rrmdir($dir);
		}
		$this->tmp_dirs = [];
	}

	// ---------- 偵測策略 ----------

	public function test_strategies_keep_only_latest_release(): void {
		$release = static fn() => 'release';
		$result  = FakePlugin::filter_update_detection_strategies(
			[
				'latest_release' => $release,
				'latest_tag'     => static fn() => 'tag',
				'branch'         => static fn() => 'branch',
			]
		);
		$this->assertSame([ 'latest_release' ], array_keys($result));
		$this->assertSame($release, $result['latest_release']);
	}

	public function test_strategies_without_release_become_empty(): void {
		$this->assertSame([], FakePlugin::filter_update_detection_strategies([ 'branch' => static fn() => 'x' ]));
		$this->assertSame([], FakePlugin::filter_update_detection_strategies(null));
	}

	// ---------- asset 檔名 ----------

	public function test_release_asset_regex_only_matches_plugin_zip(): void {
		$regex = FakePlugin::get_release_asset_regex();
		$this->assertSame(1, preg_match($regex, 'power-fake.zip'));
		$this->assertSame(1, preg_match($regex, 'POWER-FAKE.ZIP'));
		$this->assertSame(0, preg_match($regex, 'power-fake-1.0.1.zip'));
		$this->assertSame(0, preg_match($regex, 'power-fake.zip.sha256'));
		$this->assertSame(0, preg_match($regex, 'other.zip'));
	}

	public function test_release_asset_regex_is_filterable(): void {
		add_filter('power_fake_release_asset_regex', static fn() => '/^custom\.zip$/');
		$this->assertSame('/^custom\.zip$/', FakePlugin::get_release_asset_regex());
	}

	// ---------- 用真正的 PUC GitHubApi 跑完整偵測流程 ----------

	/**
	 * 重現事故：releases/latest 被限流（403），tags 正常
	 * 舊設定會退回 tag 的原始碼 zipball；新設定必須回報「沒有更新」，而且不會再去打 /tags
	 */
	public function test_rate_limited_release_falls_back_to_zipball_with_legacy_config(): void {
		\WpStub::$http_handler = $this->github([ 'releases/latest' => 403 ]);
		$api = $this->make_api();
		$api->enableReleaseAssets(); // 舊設定：PREFER_RELEASE_ASSETS + 全部策略

		$ref = $api->chooseReference('master');

		$this->assertNotNull($ref, '舊設定應該會退回 tag');
		$this->assertStringContainsString('/zipball/', $ref->downloadUrl);
	}

	public function test_rate_limited_release_reports_no_update(): void {
		\WpStub::$http_handler = $this->github([ 'releases/latest' => 403 ]);
		$api = $this->make_guarded_api();

		$this->assertNull($api->chooseReference('master'));
		$this->assertSame([ 'https://api.github.com/repos/zenbuapps/wp-power-fake/releases/latest' ], \WpStub::$requests, '不可以再打 /tags 或 branch');
	}

	public function test_release_timeout_reports_no_update(): void {
		\WpStub::$http_handler = $this->github([ 'releases/latest' => 'timeout' ]);
		$this->assertNull($this->make_guarded_api()->chooseReference('master'));
	}

	public function test_release_without_matching_asset_reports_no_update(): void {
		\WpStub::$http_handler = $this->github([ 'assets' => [ 'power-fake-1.0.1.zip' ] ]);
		$this->assertNull($this->make_guarded_api()->chooseReference('master'), '沒有 power-fake.zip 時不能用 release 的 zipball_url');
	}

	public function test_healthy_release_uses_release_asset(): void {
		\WpStub::$http_handler = $this->github([ 'assets' => [ 'power-fake-1.0.1.zip', 'power-fake.zip' ] ]);

		$ref = $this->make_guarded_api()->chooseReference('master');

		$this->assertNotNull($ref);
		$this->assertSame('1.0.1', $ref->version);
		$this->assertSame('https://github.com/zenbuapps/wp-power-fake/releases/download/v1.0.1/power-fake.zip', $ref->downloadUrl);
	}

	// ---------- 檢查頻率與失敗退避 ----------

	public function test_check_period_defaults_to_24_hours(): void {
		$this->assertSame(24, FakePlugin::get_puc_check_period());
	}

	public function test_failure_triggers_exponential_backoff(): void {
		FakePlugin::register_puc_guards();
		$before = time();

		do_action('puc_api_error', new \WP_Error('puc-no-update-source', 'x'), null, null, 'power-fake');
		$state = FakePlugin::get_puc_backoff();
		$this->assertSame(1, $state['failures']);
		$this->assertGreaterThanOrEqual($before + 3600, $state['until']);
		$this->assertLessThanOrEqual(time() + 3600, $state['until']);

		do_action('puc_api_error', new \WP_Error('puc-no-update-source', 'x'), null, null, 'power-fake');
		$this->assertGreaterThanOrEqual($before + 7200, FakePlugin::get_puc_backoff()['until']);

		for ($i = 0; $i < 10; $i++) {
			do_action('puc_api_error', new \WP_Error('puc-no-update-source', 'x'), null, null, 'power-fake');
		}
		$this->assertLessThanOrEqual(time() + 86400, FakePlugin::get_puc_backoff()['until'], '最多退避 24 小時');
	}

	public function test_backoff_ignores_other_plugins_and_minor_errors(): void {
		FakePlugin::register_puc_guards();
		do_action('puc_api_error', new \WP_Error('puc-no-update-source', 'x'), null, null, 'power-other');
		do_action('puc_api_error', new \WP_Error('puc-github-http-error', 'x'), null, null, 'power-fake');
		$this->assertSame(0, FakePlugin::get_puc_backoff()['failures']);
	}

	public function test_check_now_is_blocked_during_backoff(): void {
		update_site_option('power_fake_puc_backoff', [ 'failures' => 1, 'until' => time() + 100 ]);
		$this->assertFalse(FakePlugin::filter_puc_check_now(true, 0, 24));

		update_site_option('power_fake_puc_backoff', [ 'failures' => 1, 'until' => time() - 1 ]);
		$this->assertTrue(FakePlugin::filter_puc_check_now(true, 0, 24));
	}

	public function test_check_now_respects_original_decision(): void {
		$this->assertFalse(FakePlugin::filter_puc_check_now(false, 0, 24));
	}

	public function test_plugins_page_checks_at_most_every_6_hours(): void {
		add_filter('puc_check_now-power-fake', [ FakePlugin::class, 'filter_puc_check_now' ], 10, 3);
		add_action(
			'load-plugins.php',
			function () use ( &$result_recent, &$result_old ) {
				$result_recent = apply_filters('puc_check_now-power-fake', true, time() - 3600, 24);
				$result_old    = apply_filters('puc_check_now-power-fake', true, time() - 7 * 3600, 24);
			}
		);
		do_action('load-plugins.php');
		$this->assertFalse($result_recent);
		$this->assertTrue($result_old);
	}

	public function test_success_clears_backoff(): void {
		update_site_option('power_fake_puc_backoff', [ 'failures' => 3, 'until' => time() + 100 ]);

		FakePlugin::record_puc_check_success(null);
		$this->assertSame(3, FakePlugin::get_puc_backoff()['failures'], '失敗結果不能清掉退避');

		$info = new \stdClass();
		$this->assertSame($info, FakePlugin::record_puc_check_success($info));
		$this->assertSame(0, FakePlugin::get_puc_backoff()['failures']);
	}

	// ---------- upgrader_source_selection 防線 ----------

	public function test_update_without_vendor_is_rejected(): void {
		$source = $this->make_package('Power Fake | 測試用外掛', false);
		$result = FakePlugin::guard_upgrader_source_selection($source, dirname($source), null, [ 'plugin' => 'fake-plugin/plugin.php' ]);
		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertSame('j7_plugin_package_missing_vendor', $result->get_error_code());
	}

	public function test_update_with_vendor_passes(): void {
		$source = $this->make_package('Power Fake | 測試用外掛', true);
		$this->assertSame($source, FakePlugin::guard_upgrader_source_selection($source, dirname($source), null, [ 'plugin' => 'fake-plugin/plugin.php' ]));
	}

	public function test_other_plugin_update_is_untouched(): void {
		$source = $this->make_package('Power Fake | 測試用外掛', false);
		$this->assertSame($source, FakePlugin::guard_upgrader_source_selection($source, dirname($source), null, [ 'plugin' => 'woocommerce/woocommerce.php' ]));
	}

	public function test_uploaded_source_zip_of_own_plugin_is_rejected(): void {
		$source = $this->make_package('Power Fake | 測試用外掛', false);
		$result = FakePlugin::guard_upgrader_source_selection($source, dirname($source), null, [ 'type' => 'plugin', 'action' => 'install' ]);
		$this->assertInstanceOf(\WP_Error::class, $result);
	}

	public function test_uploaded_other_plugin_is_untouched(): void {
		$source = $this->make_package('Another Plugin', false);
		$this->assertSame($source, FakePlugin::guard_upgrader_source_selection($source, dirname($source), null, [ 'type' => 'plugin', 'action' => 'install' ]));
	}

	public function test_previous_error_passes_through(): void {
		$error = new \WP_Error('earlier', 'x');
		$this->assertSame($error, FakePlugin::guard_upgrader_source_selection($error, '', null, [ 'plugin' => 'fake-plugin/plugin.php' ]));
	}

	// ---------- helpers ----------

	/**
	 * 建立未加防線的 GitHubApi（PUC 原始行為）
	 */
	private function make_api(): GitHubApi {
		$api = new GitHubApi('https://github.com/zenbuapps/wp-power-fake');
		$api->setSlug('power-fake');
		$api->setStrategyFilterName('puc_vcs_update_detection_strategies-power-fake');
		return $api;
	}

	/**
	 * 建立套用 trait 防線的 GitHubApi（與 plugin_update_checker() 相同的設定）
	 */
	private function make_guarded_api(): GitHubApi {
		$api = $this->make_api();
		FakePlugin::configure_puc_vcs_api($api);
		FakePlugin::register_puc_guards();
		return $api;
	}

	/**
	 * 模擬 GitHub API
	 *
	 * @param array{releases/latest?: int|string, assets?: string[]} $opts
	 */
	private function github( array $opts ): callable {
		return static function ( string $url ) use ( $opts ) {
			$base = 'https://api.github.com/repos/zenbuapps/wp-power-fake';
			$path = substr(strtok($url, '?'), strlen($base));
			if ('/releases/latest' === $path) {
				$status = $opts['releases/latest'] ?? 200;
				if ('timeout' === $status) {
					return new \WP_Error('http_request_failed', 'cURL error 28: Operation timed out');
				}
				if (200 !== $status) {
					return [ 'response' => [ 'code' => $status ], 'body' => '{"message":"API rate limit exceeded"}' ];
				}
				$assets = array_map(
					static fn( string $name ) => [
						'name'                 => $name,
						'url'                  => "{$base}/releases/assets/1",
						'browser_download_url' => "https://github.com/zenbuapps/wp-power-fake/releases/download/v1.0.1/{$name}",
						'download_count'       => 1,
					],
					$opts['assets'] ?? []
				);
				$release = [
					'tag_name'    => 'v1.0.1',
					'zipball_url' => "{$base}/zipball/v1.0.1",
					'created_at'  => '2026-12-18T00:00:00Z',
					'assets'      => $assets,
					'body'        => '',
				];
				return [ 'response' => [ 'code' => 200 ], 'body' => json_encode($release) ];
			}
			if ('/tags' === $path) {
				$tags = [ [ 'name' => 'v1.0.1', 'zipball_url' => "{$base}/zipball/refs/tags/v1.0.1" ] ];
				return [ 'response' => [ 'code' => 200 ], 'body' => json_encode($tags) ];
			}
			return [ 'response' => [ 'code' => 404 ], 'body' => '{}' ];
		};
	}

	/**
	 * 建立一個解壓後的外掛目錄
	 */
	private function make_package( string $plugin_name, bool $with_vendor ): string {
		$root = sys_get_temp_dir() . '/wpt-' . bin2hex(random_bytes(4));
		$dir  = $root . '/source-dir';
		mkdir($dir, 0777, true);
		file_put_contents($dir . '/plugin.php', "<?php\n/**\n * Plugin Name: {$plugin_name}\n * Version: 1.0.1\n */\n");
		if ($with_vendor) {
			mkdir($dir . '/vendor');
			file_put_contents($dir . '/vendor/autoload.php', "<?php\n");
		}
		$this->tmp_dirs[] = $root;
		return $dir;
	}

	private function rrmdir( string $dir ): void {
		if (!is_dir($dir)) {
			return;
		}
		foreach (array_diff((array) scandir($dir), [ '.', '..' ]) as $item) {
			$path = $dir . '/' . $item;
			is_dir($path) ? $this->rrmdir($path) : unlink($path);
		}
		rmdir($dir);
	}
}
