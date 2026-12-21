<?php
/**
 * Plugin Name: Power Fake | 測試用外掛
 * Version: 1.0.0
 */

namespace J7\WpUtilsTests;

/**
 * 使用 PluginTrait 的測試外掛主類別
 */
final class FakePlugin {
	use \J7\WpUtils\Traits\PluginTrait;

	/**
	 * 直接設定 trait 的靜態屬性，略過需要完整 WordPress 的 init()
	 */
	public static function setup(): void {
		self::$app_name          = 'Power Fake';
		self::$kebab             = 'power-fake';
		self::$snake             = 'power_fake';
		self::$plugin_entry_path = __FILE__;
	}
}
