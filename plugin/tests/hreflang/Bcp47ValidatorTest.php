<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Bcp47_Validator;

final class Bcp47ValidatorTest extends TestCase {

	private Bcp47_Validator $validator;

	protected function setUp(): void {
		$this->validator = new Bcp47_Validator();
	}

	public function test_accepts_x_default(): void {
		$this->assertTrue( $this->validator->is_valid( 'x-default' ) );
	}

	public function test_accepts_bare_language(): void {
		$this->assertTrue( $this->validator->is_valid( 'en' ) );
		$this->assertTrue( $this->validator->is_valid( 'fr' ) );
		$this->assertTrue( $this->validator->is_valid( 'de' ) );
	}

	public function test_accepts_language_region(): void {
		$this->assertTrue( $this->validator->is_valid( 'en-US' ) );
		$this->assertTrue( $this->validator->is_valid( 'pt-BR' ) );
		$this->assertTrue( $this->validator->is_valid( 'en-GB' ) );
	}

	public function test_accepts_language_script_region(): void {
		$this->assertTrue( $this->validator->is_valid( 'zh-Hant-TW' ) );
	}

	public function test_accepts_un_m49_numeric_region(): void {
		$this->assertTrue( $this->validator->is_valid( 'es-419' ) );
	}

	public function test_rejects_unknown_language(): void {
		$this->assertFalse( $this->validator->is_valid( 'zz' ) );
		$this->assertFalse( $this->validator->is_valid( 'xx-US' ) );
	}

	public function test_rejects_unknown_region(): void {
		$this->assertFalse( $this->validator->is_valid( 'en-ZZ' ) );
	}

	public function test_rejects_malformed(): void {
		$this->assertFalse( $this->validator->is_valid( '' ) );
		$this->assertFalse( $this->validator->is_valid( 'english' ) );
		$this->assertFalse( $this->validator->is_valid( 'en_US' ) );
		$this->assertFalse( $this->validator->is_valid( 'EN' ) );
		$this->assertFalse( $this->validator->is_valid( 'en-us' ) );
	}
}
