<?php
/**
 * repo 轉移 owner 後，私有 release asset 下載認證的單元測試
 */

declare(strict_types=1);

namespace J7\WpUtilsTests\Unit;

use J7\WpUtilsTests\FakePlugin;
use PHPUnit\Framework\TestCase;

/**
 * 驗證：github_repo 還是舊 owner 時，新 owner 的 asset 下載也會帶上認證；其他網址不受影響
 */
final class TransferredRepoTest extends TestCase {

	private const OWN    = [ 'plugin' => 'fake-plugin/plugin.php' ];
	private const ASSET  = 'https://api.github.com/repos/zenbuapps/wp-power-fake/releases/assets/123456';
	private const TOKEN  = 'ghp_' . 'FakeTokenForUnitTest0123456789abcdef';

	protected function setUp(): void {
		\WpStub::reset();
		FakePlugin::setup();
		FakePlugin::$github_repo = 'https://github.com/j7-dev/wp-power-fake';
		FakePlugin::$puc_pat     = self::TOKEN;
	}

	protected function tearDown(): void {
		FakePlugin::$puc_pat     = null;
		FakePlugin::$github_repo = '';
	}

	/** @return array<string, array{0: string, 1: string, 2: bool}> */
	public static function provide_urls(): array {
		return [
			'新 owner 的 asset'          => [ 'https://github.com/j7-dev/wp-power-fake', self::ASSET, true ],
			'github_repo 結尾有斜線'     => [ 'https://github.com/j7-dev/wp-power-fake/', self::ASSET, true ],
			'github_repo 帶 .git'        => [ 'https://github.com/j7-dev/wp-power-fake.git', self::ASSET, true ],
			'同 owner（PUC 自己會處理）' => [ 'https://github.com/zenbuapps/wp-power-fake', self::ASSET, false ],
			'不同 repo 名稱'             => [ 'https://github.com/j7-dev/wp-power-other', self::ASSET, false ],
			'browser_download_url'       => [ 'https://github.com/j7-dev/wp-power-fake', 'https://github.com/zenbuapps/wp-power-fake/releases/download/v1.0.0/power-fake.zip', false ],
			'zipball'                    => [ 'https://github.com/j7-dev/wp-power-fake', 'https://api.github.com/repos/zenbuapps/wp-power-fake/zipball/v1.0.0', false ],
			'http 不是 https'            => [ 'https://github.com/j7-dev/wp-power-fake', 'http://api.github.com/repos/zenbuapps/wp-power-fake/releases/assets/1', false ],
		];
	}

	/**
	 * @dataProvider provide_urls
	 */
	public function test_is_transferred_asset_url( string $repo, string $url, bool $expected ): void {
		FakePlugin::$github_repo = $repo;
		$this->assertSame($expected, FakePlugin::is_transferred_asset_url($url));
	}

	public function test_adds_auth_only_for_that_asset_url(): void {
		$this->assertFalse(FakePlugin::authorize_transferred_asset_download(false, self::ASSET, null, self::OWN));

		$args = \apply_filters('http_request_args', [ 'headers' => [ 'User-Agent' => 'x' ] ], self::ASSET);
		$this->assertSame('application/octet-stream', $args['headers']['Accept']);
		$this->assertSame('token ' . self::TOKEN, $args['headers']['Authorization']);
		$this->assertSame('x', $args['headers']['User-Agent']);

		$other = \apply_filters('http_request_args', [ 'headers' => [] ], 'https://api.github.com/repos/zenbuapps/other/releases/assets/1');
		$this->assertArrayNotHasKey('Authorization', $other['headers']);
	}

	public function test_skips_without_token(): void {
		FakePlugin::$puc_pat = '';
		FakePlugin::authorize_transferred_asset_download(false, self::ASSET, null, self::OWN);
		$args = \apply_filters('http_request_args', [ 'headers' => [] ], self::ASSET);
		$this->assertArrayNotHasKey('Authorization', $args['headers']);
	}

	public function test_skips_other_plugin_update(): void {
		FakePlugin::authorize_transferred_asset_download(false, self::ASSET, null, [ 'plugin' => 'woocommerce/woocommerce.php' ]);
		$args = \apply_filters('http_request_args', [ 'headers' => [] ], self::ASSET);
		$this->assertArrayNotHasKey('Authorization', $args['headers']);
	}

	public function test_keeps_previous_reply(): void {
		$error = new \WP_Error();
		$this->assertSame($error, FakePlugin::authorize_transferred_asset_download($error, self::ASSET, null, self::OWN));
		$args = \apply_filters('http_request_args', [ 'headers' => [] ], self::ASSET);
		$this->assertArrayNotHasKey('Authorization', $args['headers']);
	}

	public function test_redirect_to_other_host_strips_auth(): void {
		$location = 'https://objects.githubusercontent.com/github-production-release-asset/1?x=1';
		$headers  = [ 'Authorization' => 'token ' . self::TOKEN, 'Accept' => 'application/octet-stream' ];
		FakePlugin::strip_auth_header_on_redirect($location, $headers);
		$this->assertArrayNotHasKey('Authorization', $headers);
		$this->assertSame('application/octet-stream', $headers['Accept']);
	}

	public function test_redirect_within_api_keeps_auth(): void {
		$location = 'https://api.github.com/repositories/1/releases/assets/123456';
		$headers  = [ 'Authorization' => 'token ' . self::TOKEN ];
		FakePlugin::strip_auth_header_on_redirect($location, $headers);
		$this->assertArrayHasKey('Authorization', $headers);
	}
}
