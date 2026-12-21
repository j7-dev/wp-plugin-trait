<?php
/**
 * .puc_pat 解析的單元測試
 */

declare(strict_types=1);

namespace J7\WpUtilsTests\Unit;

use J7\WpUtilsTests\FakePlugin;
use PHPUnit\Framework\TestCase;

/**
 * 驗證：原始 token 與 base64 token 兩種 .puc_pat 格式都能拿到正確的 token
 */
final class PucPatTest extends TestCase {

	/** 測試用假 token（非真實憑證） */
	private const FAKE_GHP = 'ghp_' . 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789';

	/** 測試用假 fine-grained token（非真實憑證） */
	private const FAKE_FINE = 'github_pat_' . '11ABCDEFG0123456789_abcdefghijklmnopqrstuvwxyz';

	/** 測試用假 classic 40 碼 hex token（非真實憑證） */
	private const FAKE_HEX = '0123456789abcdef0123456789abcdef01234567';

	/** @var string 暫存外掛目錄 */
	private string $dir = '';

	protected function setUp(): void {
		\WpStub::reset();
		FakePlugin::setup();
		FakePlugin::$puc_pat = null;
		$this->dir           = \sys_get_temp_dir() . '/puc-pat-' . \bin2hex(\random_bytes(4));
		\mkdir($this->dir);
		FakePlugin::$dir = $this->dir;
	}

	protected function tearDown(): void {
		@\unlink($this->dir . '/.puc_pat');
		@\rmdir($this->dir);
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function provide_contents(): array {
		return [
			'base64 ghp token'                 => [ \base64_encode(self::FAKE_GHP), self::FAKE_GHP ],
			'base64 token 尾端換行'            => [ \base64_encode(self::FAKE_GHP . "\n") . "\n", self::FAKE_GHP ],
			'原始 ghp token（partner-server）' => [ self::FAKE_GHP . "\n", self::FAKE_GHP ],
			'原始 fine-grained token'          => [ self::FAKE_FINE, self::FAKE_FINE ],
			'base64 fine-grained token'        => [ \base64_encode(self::FAKE_FINE), self::FAKE_FINE ],
			'原始 classic hex token'           => [ self::FAKE_HEX, self::FAKE_HEX ],
			'base64 classic hex token'         => [ \base64_encode(self::FAKE_HEX), self::FAKE_HEX ],
			'空檔案'                           => [ "  \n", '' ],
			'不是 base64 的雜訊'               => [ 'not a token !!', '' ],
			'解碼後是二進位亂碼'               => [ \base64_encode("\x82\x00\xff"), '' ],
		];
	}

	/**
	 * @dataProvider provide_contents
	 */
	public function test_parse_puc_pat( string $contents, string $expected ): void {
		$this->assertSame($expected, FakePlugin::parse_puc_pat($contents));
	}

	public function test_set_puc_pat_reads_raw_token_file(): void {
		\file_put_contents($this->dir . '/.puc_pat', self::FAKE_GHP . "\n");
		FakePlugin::set_puc_pat();
		$this->assertSame(self::FAKE_GHP, FakePlugin::$puc_pat);
	}

	public function test_set_puc_pat_reads_base64_token_file(): void {
		\file_put_contents($this->dir . '/.puc_pat', \base64_encode(self::FAKE_GHP));
		FakePlugin::set_puc_pat();
		$this->assertSame(self::FAKE_GHP, FakePlugin::$puc_pat);
	}

	public function test_set_puc_pat_without_file_keeps_null(): void {
		FakePlugin::set_puc_pat();
		$this->assertNull(FakePlugin::$puc_pat);
	}
}
