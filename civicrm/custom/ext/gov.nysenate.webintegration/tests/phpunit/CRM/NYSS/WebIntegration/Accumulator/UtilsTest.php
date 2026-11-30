<?php
declare(strict_types = 1);

use CRM_NYSS_WebIntegration_Accumulator_Utils as Utils;

// Utils::allowsAnonymous() uses get_config_instance_list() from
// bluebird_config.php, which only defines functions and constants.
require_once dirname(__DIR__, 9) . '/scripts/bluebird_config.php';

/**
 * Pure unit tests (no database) for the import helpers in Utils.
 */
class CRM_NYSS_WebIntegration_Accumulator_UtilsTest extends \PHPUnit\Framework\TestCase {

  /**
   * Trimmed version of a real anonymous senator contact webform submission.
   */
  private const CONTACT_FORM_EVENT_DATA = '{"user_info":{"id":0,"email":"","first_name":"","last_name":"","address":"","city":"","state":"","zipcode":"","dob":"","gender":""},"event_info":{"form_id":"senator_contact_webform","form_title":"Senator Contact Webform","form_values":[{"field":"first_name","value":"Nate"},{"field":"from_email","value":"nfrank@nysenate.gov"},{"field":"Street Address","value":"Test Street"}],"stub":"senator_contact_webform-patricia-fahy"},"request_info":{"url":"\/senators\/patricia-fahy\/contact","post":{"captcha_sid":"26465063","captcha_token":"XsYx-ScRx"},"referer":"https:\/\/example.org\/contact"}}';

  // -------------------------------------------------------------------------
  // allowsAnonymous()
  // -------------------------------------------------------------------------

  public function testOnlyInstancesTurnedOnAreReturned(): void {
    $bb_config = $this->parseConfig('
      [globals]
      [instance:sd01]
      website.allow_anonymous = 1
      [instance:sd02]
      [instance:sd03]
      website.allow_anonymous = 0
      [instance:sd04]
      website.allow_anonymous = 1
    ');

    $this->assertSame(['sd01', 'sd04'], Utils::allowsAnonymous($bb_config));
  }

  public function testGlobalsValueIsIgnored(): void {
    $bb_config = $this->parseConfig('
      [globals]
      website.allow_anonymous = 1
      [instance:sd01]
      [instance:sd02]
      website.allow_anonymous = 1
    ');

    $this->assertSame(['sd02'], Utils::allowsAnonymous($bb_config));
  }

  public function testIniBooleanSpellings(): void {
    $bb_config = $this->parseConfig('
      [instance:one]
      website.allow_anonymous = 1
      [instance:on]
      website.allow_anonymous = on
      [instance:yes]
      website.allow_anonymous = yes
      [instance:true]
      website.allow_anonymous = true
      [instance:zero]
      website.allow_anonymous = 0
      [instance:off]
      website.allow_anonymous = off
      [instance:no]
      website.allow_anonymous = no
      [instance:false]
      website.allow_anonymous = false
      [instance:empty]
      website.allow_anonymous =
    ');

    $this->assertSame(['one', 'on', 'yes', 'true'], Utils::allowsAnonymous($bb_config));
  }

  public function testNonInstanceSectionsAreIgnored(): void {
    $bb_config = $this->parseConfig('
      [globals]
      website.allow_anonymous = 1
      [instance_sets]
      website.allow_anonymous = 1
      [something:sd01]
      website.allow_anonymous = 1
    ');

    $this->assertSame([], Utils::allowsAnonymous($bb_config));
  }

  public function testNoInstances(): void {
    $this->assertSame([], Utils::allowsAnonymous([]));
  }

  // -------------------------------------------------------------------------
  // buildRemoteQuery()
  // -------------------------------------------------------------------------

  public function testLoggedInOnlyWhenNoAnonymousInstances(): void {
    $query = Utils::buildRemoteQuery(42);

    $this->assertSame([':currentmax' => 42], $query['params']);
    $this->assertStringContainsString('a.id > :currentmax', $query['sql']);
    $this->assertStringContainsString("a.target_shortname <> ''", $query['sql']);
    $this->assertStringContainsString('a.user_id IS NOT NULL AND a.user_id != 0', $query['sql']);
    $this->assertStringNotContainsString(' IN (', $query['sql']);
    $this->assertStringNotContainsString(':anon', $query['sql']);
  }

  public function testAnonymousBranchUsesBoundPlaceholders(): void {
    $query = Utils::buildRemoteQuery(7, ['krueger', 'mcdonald', 'oppenheimer']);

    $this->assertStringContainsString('a.target_shortname IN (:anon0, :anon1, :anon2)', $query['sql']);
    $this->assertSame('krueger', $query['params'][':anon0']);
    $this->assertSame('mcdonald', $query['params'][':anon1']);
    $this->assertSame('oppenheimer', $query['params'][':anon2']);
    $this->assertSame('poll', $query['params'][':anon_event_type']);
    $this->assertSame('webform', $query['params'][':anon_event_action']);
    $this->assertSame(7, $query['params'][':currentmax']);

    foreach (['krueger', 'mcdonald', 'oppenheimer', 'webform'] as $value) {
      $this->assertStringNotContainsString($value, $query['sql'], "[$value] must be bound, not interpolated");
    }
  }

  public function testAnonymousBranchIsOredWithLoggedInCondition(): void {
    $sql = preg_replace('/\s+/', ' ', Utils::buildRemoteQuery(0, ['smith'])['sql']);
    $this->assertStringContainsString(
      "AND ( (a.user_id IS NOT NULL AND a.user_id != 0) OR (a.event_type = :anon_event_type AND a.event_action = :anon_event_action AND a.target_shortname IN (:anon0)) )",
      $sql
    );
  }

  public function testDuplicateShortnamesCollapsed(): void {
    $query = Utils::buildRemoteQuery(0, ['smith', 'smith']);
    $this->assertStringContainsString('IN (:anon0)', $query['sql']);
    $this->assertArrayNotHasKey(':anon1', $query['params']);
  }

  public function testEveryPlaceholderHasAParam(): void {
    $query = Utils::buildRemoteQuery(0, ['a', 'b']);
    preg_match_all('/:[a-z_0-9]+/', $query['sql'], $matches);
    $placeholders = array_unique($matches[0]);
    sort($placeholders);
    $param_keys = array_keys($query['params']);
    sort($param_keys);
    $this->assertSame($param_keys, array_values($placeholders));
  }

  // -------------------------------------------------------------------------
  // stripRequestInfo()
  // -------------------------------------------------------------------------

  public function testStripRequestInfoRemovesRequestInfo(): void {
    $stripped = Utils::stripRequestInfo(self::CONTACT_FORM_EVENT_DATA);
    $decoded = json_decode($stripped);

    $this->assertFalse(property_exists($decoded, 'request_info'));
    $this->assertStringNotContainsString('captcha', $stripped);
  }

  public function testStripRequestInfoKeepsUserAndEventInfo(): void {
    $original = json_decode(self::CONTACT_FORM_EVENT_DATA);
    $decoded = json_decode(Utils::stripRequestInfo(self::CONTACT_FORM_EVENT_DATA));

    $this->assertEquals($original->user_info, $decoded->user_info);
    $this->assertEquals($original->event_info, $decoded->event_info);
  }

  public function testStripRequestInfoMatchesPlainJsonEncode(): void {
    // Same encoding as the pre-refactor import (no JSON_UNESCAPED_* flags):
    // non-ASCII characters come out as \uXXXX escapes.
    $name = 'Ren' . mb_chr(0xE9) . 'e ' . mb_chr(0x2B50);
    $json = json_encode(['user_info' => ['first_name' => $name], 'event_info' => new stdClass(), 'request_info' => new stdClass()], JSON_UNESCAPED_UNICODE);
    $backslash = chr(92);
    $expected = '{"user_info":{"first_name":"Ren' . $backslash . 'u00e9e ' . $backslash . 'u2b50"},"event_info":{}}';
    $this->assertSame($expected, Utils::stripRequestInfo($json));
  }

  public function testStripRequestInfoWithoutRequestInfoIsHarmless(): void {
    $json = '{"user_info":{"id":5},"event_info":{"bill_number":"S123"}}';
    $this->assertSame($json, Utils::stripRequestInfo($json));
  }

  public function testStripRequestInfoNullPassesThrough(): void {
    $this->assertNull(Utils::stripRequestInfo(NULL));
  }

  /**
   * @dataProvider nonObjectJsonProvider
   */
  public function testStripRequestInfoNonObjectReturnedUnchanged(string $input): void {
    $this->assertSame($input, Utils::stripRequestInfo($input));
  }

  public static function nonObjectJsonProvider(): array {
    return [
      'invalid json' => ['{not json'],
      'empty string' => [''],
      'json array' => ['[1,2,3]'],
      'json scalar' => ['"text"'],
    ];
  }

  // -------------------------------------------------------------------------
  // helpers
  // -------------------------------------------------------------------------

  /**
   * Parses bluebird.cfg-style text the same way get_bluebird_config() parses
   * the real file.
   */
  private function parseConfig(string $ini): array {
    $bb_config = parse_ini_string(preg_replace('/^\s+/m', '', $ini), TRUE);
    $this->assertIsArray($bb_config, 'test config must parse');
    return $bb_config;
  }

}
