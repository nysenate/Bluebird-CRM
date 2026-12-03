<?php
declare(strict_types = 1);

use CRM_NYSS_BAO_Integration_WebsiteEventData as WebsiteEventData;

/**
 * Pure unit tests (no database) for building contacts from anonymous website
 * contact form submissions (NYSS #18128): the form value -> user_info mapping
 * and the contact params passed to matchContact()/createContact().
 */
class CRM_NYSS_BAO_Integration_WebsiteEventDataTest extends \PHPUnit\Framework\TestCase {

  /**
   * form_values from a real anonymous senator contact form submission
   * (11/23 test), with a valid zip and a phone added.
   */
  private const CONTACT_FORM_VALUES = [
    ['field' => 'Inquiry', 'value' => 'general_inquiry'],
    ['field' => 'first_name', 'value' => 'Pat'],
    ['field' => 'last_name', 'value' => 'Doe'],
    ['field' => 'Subject', 'value' => 'Test subject'],
    ['field' => 'Message', 'value' => 'Test message'],
    ['field' => 'from_email', 'value' => 'pat.doe@example.org'],
    ['field' => 'phone', 'value' => '518-555-1234'],
    ['field' => 'Street Address', 'value' => '23 Hope Street'],
    ['field' => 'city', 'value' => 'Albany'],
    ['field' => 'zip', 'value' => '12203'],
    ['field' => 'tid', 'value' => '211007'],
  ];

  public function testContactFormSubmissionBuildsContactParams(): void {
    $params = $this->anonymous(self::CONTACT_FORM_VALUES)->getContactParams();

    $this->assertSame('Pat', $params['first_name']);
    $this->assertSame('Doe', $params['last_name']);
    $this->assertSame('pat.doe@example.org', $params['email']);
    $this->assertSame('518-555-1234', $params['phone']);
    $this->assertSame('23 Hope Street', $params['street_address']);
    $this->assertSame('Albany', $params['city']);
    $this->assertSame('12203', $params['postal_code']);
    $this->assertSame('NY', $params['state']);
    $this->assertSame('NY', $params['state_province']);
    $this->assertSame('website_anonymous', $params[CRM_NYSS_BAO_Integration_Website::CONTACT_SOURCE_OVERRIDE_KEY]);
    $this->assertArrayNotHasKey('custom_60', $params);
    $this->assertNull($params['web_user_id']);
  }

  public function testOtherFormFieldsAreNotMapped(): void {
    $user_info = $this->anonymous(self::CONTACT_FORM_VALUES)->getUserInfo();

    foreach (['Inquiry', 'inquiry', 'Subject', 'subject', 'Message', 'message', 'tid'] as $property) {
      $this->assertFalse(property_exists($user_info, $property), $property);
    }
  }

  public function testRawUserInfoStaysBlank(): void {
    $data = $this->anonymous(self::CONTACT_FORM_VALUES);

    $this->assertSame('', $data->getRawUserInfo()->first_name);
    $this->assertSame('', $data->getRawUserInfo()->email);
    $this->assertSame('Pat', $data->getUserInfo()->first_name);
  }

  public function aliasProvider(): array {
    return [
      'firstname' => ['FirstName', 'first_name', 'Pat'],
      'first name' => ['First Name', 'first_name', 'Pat'],
      'lastname' => ['lastname', 'last_name', 'Doe'],
      'last name' => ['Last Name', 'last_name', 'Doe'],
      'email' => ['email', 'email', 'pat@example.org'],
      'email address' => ['Email Address', 'email', 'pat@example.org'],
      'street_address' => ['street_address', 'address', '1 Main St'],
      'address1' => ['address1', 'address', '1 Main St'],
      'address 1' => ['Address 1', 'address', '1 Main St'],
      'zipcode' => ['zipcode', 'zipcode', '12203'],
      'zip code' => ['Zip Code', 'zipcode', '12203'],
      'postal_code' => ['postal_code', 'zipcode', '12203'],
      'postalcode' => ['PostalCode', 'zipcode', '12203'],
      'phone' => ['Phone', 'phone', '5185551234'],
      'city' => ['City', 'city', 'Albany'],
    ];
  }

  /**
   * @dataProvider aliasProvider
   */
  public function testAliasMapsToProperty(string $field, string $property, string $value): void {
    $user_info = $this->anonymous([['field' => $field, 'value' => $value]])->getUserInfo();

    $this->assertSame($value, $user_info->$property);
  }

  public function unmappedFieldProvider(): array {
    return [
      'first' => ['first'],
      'suffixed duplicate street' => ['street_10_'],
      'suffixed duplicate city' => ['city_11_'],
      'business email' => ['business_email'],
    ];
  }

  /**
   * @dataProvider unmappedFieldProvider
   */
  public function testUnmappedFieldIsIgnored(string $field): void {
    $user_info = $this->anonymous([['field' => $field, 'value' => 'something']])->getUserInfo();

    $this->assertSame('', $user_info->first_name);
    $this->assertSame('', $user_info->address);
    $this->assertSame('', $user_info->city);
    $this->assertSame('', $user_info->email);
  }

  public function testNormalizeFormFieldName(): void {
    $this->assertSame('street_address', WebsiteEventData::normalizeFormFieldName('Street Address'));
    $this->assertSame('address_1', WebsiteEventData::normalizeFormFieldName(' Address #1 '));
    $this->assertSame('street_10', WebsiteEventData::normalizeFormFieldName('street_10_'));
    $this->assertSame('firstname', WebsiteEventData::normalizeFormFieldName('FirstName'));
  }

  public function testFirstNonEmptyAliasWins(): void {
    $user_info = $this->anonymous([
      ['field' => 'email', 'value' => ''],
      ['field' => 'from_email', 'value' => 'first@example.org'],
      ['field' => 'email_address', 'value' => 'second@example.org'],
    ])->getUserInfo();

    $this->assertSame('first@example.org', $user_info->email);
  }

  public function zipProvider(): array {
    return [
      'five digits' => ['12203', '12203', NULL],
      'zip+4 with dash' => ['12203-1234', '12203', '1234'],
      'zip+4 without dash' => ['122031234', '12203', '1234'],
      'padded' => [' 12203 ', '12203', NULL],
      'state in zip field' => ['NY', '', NULL],
      'too short' => ['1220', '', NULL],
      'letters' => ['1220A', '', NULL],
    ];
  }

  /**
   * @dataProvider zipProvider
   */
  public function testZipMustBeFiveDigitsOrZipPlusFour(string $zip, string $expected, ?string $suffix): void {
    $user_info = $this->anonymous([['field' => 'zip', 'value' => $zip]])->getUserInfo();

    $this->assertSame($expected, $user_info->zipcode);
    $this->assertSame($suffix, $user_info->zipcode_suffix ?? NULL);
  }

  public function testInvalidEmailIsIgnored(): void {
    $data = $this->anonymous($this->withValue('from_email', 'not an email'));

    $this->assertSame('', $data->getEmail());
    $this->assertSame([], $data->getContactParams());
  }

  public function testStateDefaultsToNyOnlyWithAddressInformation(): void {
    $this->assertSame('NY', $this->anonymous([['field' => 'city', 'value' => 'Albany']])->getState());
    $this->assertSame('NY', $this->anonymous([['field' => 'zip', 'value' => '12203']])->getState());
    $this->assertSame('', $this->anonymous([['field' => 'first_name', 'value' => 'Pat']])->getState());
    // a zip that is ignored is not address information
    $this->assertSame('', $this->anonymous([['field' => 'zip', 'value' => 'NY']])->getState());
  }

  public function requiredFieldProvider(): array {
    return [
      'first name' => ['first_name'],
      'last name' => ['last_name'],
      'email' => ['from_email'],
    ];
  }

  /**
   * @dataProvider requiredFieldProvider
   */
  public function testMissingRequiredFieldGivesNoContactParams(string $field): void {
    $this->assertSame([], $this->anonymous($this->withValue($field, ''))->getContactParams());
    $this->assertSame([], $this->anonymous($this->withoutField($field))->getContactParams());
  }

  /**
   * Only first name, last name and email are required.
   */
  public function testOptionalFieldsMayBeMissing(): void {
    $form_values = [
      ['field' => 'first_name', 'value' => 'Pat'],
      ['field' => 'last_name', 'value' => 'Doe'],
      ['field' => 'from_email', 'value' => 'pat.doe@example.org'],
    ];
    $params = $this->anonymous($form_values)->getContactParams();

    $this->assertSame('Pat', $params['first_name']);
    $this->assertNull($params['phone']);
    $this->assertSame('', $params['street_address']);
    $this->assertSame('', $params['state']);
  }

  public function testEmojiIsStrippedFromFormValues(): void {
    $data = $this->anonymous($this->withValue('first_name', "Pat\u{1F600}"));

    $this->assertSame('Pat', $data->getFirstName());
  }

  public function testMalformedFormValuesAreSkipped(): void {
    $form_values = array_merge([
      'not an object',
      ['value' => 'no field'],
      ['field' => 'city', 'value' => ['not', 'scalar']],
    ], self::CONTACT_FORM_VALUES);

    $this->assertSame('Albany', $this->anonymous($form_values)->getCity());
  }

  public function testAnonymousWithoutFormValues(): void {
    $data = $this->makeEventData(0, ['form_id' => 'senator_contact_webform']);

    $this->assertSame('', $data->getFirstName());
    $this->assertSame([], $data->getContactParams());
  }

  /**
   * Logged-in users: user_info comes from the website profile, form values
   * are ignored, and the contact params are unchanged (no Contact Source or
   * phone, either name is enough).
   */
  public function testLoggedInUserIgnoresFormValues(): void {
    $user_info = ['id' => 42, 'email' => 'user@example.org', 'first_name' => 'Lee', 'last_name' => '',
      'address' => '', 'city' => '', 'state' => '', 'zipcode' => ''];
    $data = $this->makeEventData(42, ['form_values' => $this->toObjects(self::CONTACT_FORM_VALUES)], $user_info);
    $params = $data->getContactParams();

    $this->assertSame('Lee', $params['first_name']);
    $this->assertSame('', $params['last_name']);
    $this->assertSame('user@example.org', $params['email']);
    $this->assertSame('', $params['city']);
    $this->assertSame(42, $params['web_user_id']);
    $this->assertArrayNotHasKey(CRM_NYSS_BAO_Integration_Website::CONTACT_SOURCE_OVERRIDE_KEY, $params);
    $this->assertArrayNotHasKey('phone', $params);
  }

  // -------------------------------------------------------------------------
  // helpers
  // -------------------------------------------------------------------------

  private function anonymous(array $form_values): WebsiteEventData {
    return $this->makeEventData(0, [
      'form_id' => 'senator_contact_webform',
      'target_only' => TRUE,
      'form_values' => $this->toObjects($form_values),
    ]);
  }

  private function withValue(string $field, string $value): array {
    return array_map(fn($fv) => $fv['field'] === $field ? ['field' => $field, 'value' => $value] : $fv, self::CONTACT_FORM_VALUES);
  }

  private function withoutField(string $field): array {
    return array_values(array_filter(self::CONTACT_FORM_VALUES, fn($fv) => $fv['field'] !== $field));
  }

  /**
   * json_decode() gives form values as objects; anything that isn't an array
   * is passed through unchanged.
   */
  private function toObjects(array $form_values): array {
    return array_map(fn($fv) => is_array($fv) ? (object) $fv : $fv, $form_values);
  }

  /**
   * Builds WebsiteEventData from a fake accumulator poll/webform row
   * targeting "smith". Anonymous rows (user_id 0) get the blank user_info the
   * website sends.
   */
  private function makeEventData(int $user_id, array $event_info, ?array $user_info = NULL): WebsiteEventData {
    $user_info ??= ['id' => 0, 'email' => '', 'first_name' => '', 'last_name' => '', 'address' => '',
      'city' => '', 'state' => '', 'zipcode' => '', 'dob' => '', 'gender' => ''];
    $event_info += ['form_title' => 'Senator Contact Webform'];

    // WebsiteEventData takes a CRM_Core_DAO row; skip the DAO constructor so
    // no database is needed.
    $row = new class extends CRM_Core_DAO {

      public function __construct() {}

    };
    $row->user_id = $user_id;
    $row->user_shortname = $user_id ? 'smith' : '';
    $row->user_district = $user_id ? 1 : 0;
    $row->target_shortname = 'smith';
    $row->target_district = 1;
    $row->event_type = 'poll';
    $row->event_action = 'webform';
    $row->created_at = '2026-11-23 12:00:00';
    $row->event_data = json_encode(['user_info' => (object) $user_info, 'event_info' => $event_info]);

    return new WebsiteEventData($row);
  }

}
