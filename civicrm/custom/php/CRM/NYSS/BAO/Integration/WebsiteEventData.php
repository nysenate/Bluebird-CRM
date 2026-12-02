<?php

use PhpParser\Node\Expr\Cast\Object_;

class CRM_NYSS_BAO_Integration_WebsiteEventData {

  /**
   * Identifies the user's district. includes district ID and
   * shortname (typically the senator's last name).
   *
   * @var \CRM_NYSS_BAO_Integration_SenateDistrict
   */
  protected CRM_NYSS_BAO_Integration_SenateDistrict $user_district;

  /**
   * Identifies the target district, which is the district that should receive
   * the event type. This is often the same as $user_district, but not
   * necessarily. It includes district ID and shortname.
   *
   * @var \CRM_NYSS_BAO_Integration_SenateDistrict
   */
  protected CRM_NYSS_BAO_Integration_SenateDistrict $target_district;

  /**
   * @var string Event Type -- a general classification of events
   */
  protected string $event_type;

  /**
   * @var string Event Action -- specifies what action was taken and is the best
   * indicator for how to process the event.
   */
  protected string $event_action;

  /**
   * @var object Most user specific information is stored here.
   */
  protected object $user_info;

  /**
   * @var object Might not be necessary, but at one point I noticed $user_info
   * being mutated / modified. So, I wanted a place to store the original data
   * with no mutations.
   */
  protected object $raw_user_info;

  /**
   * Stores information unique to the event type. Data will change depending on
   * the type of event.
   *
   * @var object|\stdClass
   */
  protected object $event_info;

  /**
   * Typically this would be stored on $user_info, but because it's a
   * DateTime and needs to be treated as such, the quick fix is to make
   * it its own property since $user_info is a generic object and doesn't
   * specify property data types
   *
   * @var \DateTime
   */
  protected DateTime $dob;

  /**
   * @var \DateTime Date that the event was created
   */
  protected DateTime $created_at;

  /**
   * @var int Website user ID from the accumulator's user_id column. 0 for
   * anonymous submissions.
   */
  protected int $user_id = 0;

  /**
   * Maps webform field names to user_info properties for anonymous
   * submissions, whose user_info is blank. The names come from the senator
   * contact form (first_name, last_name, from_email, phone, Street Address,
   * city, zip), plus a few common variations.
   *
   * Keys are normalized field names
   * @see normalizeFormFieldName()
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public const CONTACT_FORM_FIELD_MAP = [
    'first_name' => 'first_name',
    'firstname' => 'first_name',
    'last_name' => 'last_name',
    'lastname' => 'last_name',
    'from_email' => 'email',
    'email' => 'email',
    'email_address' => 'email',
    'phone' => 'phone',
    'street_address' => 'address',
    'address1' => 'address',
    'address_1' => 'address',
    'city' => 'city',
    'zip' => 'zipcode',
    'zipcode' => 'zipcode',
    'zip_code' => 'zipcode',
    'postal_code' => 'zipcode',
    'postalcode' => 'zipcode',
  ];

  /**
   * Default State for when a webform event doesn't include one.
   */
  public const DEFAULT_STATE = 'NY';

  public function __construct(CRM_Core_DAO $data) {
    // user_id (NULL or 0 for anonymous submissions)
    $this->user_id = (int) ($data->user_id ?? 0);

    // event_type
    if (!empty($data->event_type)) {
      $this->event_type = $data->event_type;
    }
    else {
      throw new InvalidArgumentException("Event type cannot be empty.");
    }

    // event_action
    if (!empty($data->event_action)) {
      $this->event_action = $data->event_action;
    }
    else {
      throw new InvalidArgumentException("Event action cannot be empty.");
    }

    // event_data
    if (!empty($data->event_data)) {
      $event_data = json_decode($data->event_data);

      if (empty($event_data->user_info)) {
        throw new InvalidArgumentException("user_info parameter cannot be empty.");
      }

      $this->user_info = $event_data->user_info;
      // user_info could be altered. Store a copy that won't change
      $this->raw_user_info = clone $event_data->user_info;

      if (!empty($event_data->event_info)) {
        $this->event_info = $event_data->event_info;
      }
      else {
        $this->event_info = new stdClass();
      }
    }
    else {
      throw new InvalidArgumentException("Event data cannot be empty.");
    }

    // Anonymous submissions have a blank user_info; the person's details are
    // in the form values.
    if ($this->isAnonymous() && is_array($this->event_info->form_values ?? NULL)) {
      $this->loadUserInfoFromForm();
    }

    // clean user info
    $this->cleanUserInfo();

    // user_district and user_shortname
    if (!empty($data->user_shortname) && $data->user_district > 0) {
      $this->user_district = new CRM_NYSS_BAO_Integration_SenateDistrict($data->user_district, $data->user_shortname);
    }

    // target_district and target_shortname
    if (!empty($data->target_shortname) && $data->target_district > 0) {
      $this->target_district = new CRM_NYSS_BAO_Integration_SenateDistrict($data->target_district, $data->target_shortname);
    }
    else {
      throw new InvalidArgumentException("target district/shortname cannot be empty.");
    }

    // created_at
    $this->created_at = new DateTime($data->created_at);

    // gender comes from user_info... not gender field
    if (!empty($this->user_info->gender)) {
      switch ($this->user_info->gender) {
        case 'male':
          $this->setGender(CRM_NYSS_BAO_Integration_WebsiteEventData_Gender::MALE);
          break;
        case 'female':
          $this->setGender(CRM_NYSS_BAO_Integration_WebsiteEventData_Gender::FEMALE);
          break;
        case 'other':
          $this->setGender(CRM_NYSS_BAO_Integration_WebsiteEventData_Gender::OTHER);
          break;
        default:
      }
    }

    // date of birth taken from user_info ... not dob field
    if (!empty($this->user_info->dob)) {
      $this->setDob(new DateTime($this->user_info->dob));
      // $dob->format('Y-m-d')
    }

    return $this;
  }

  /**
   * For backwards compatibility with
   * CRM_NYSS_BAO_Integration_Website::matchContact() returns an array with
   * contact information as expected and used by other classes.
   *
   * @return array
   */
  public function getContactParams(): array {
    // NYSS #18128: an anonymous submission needs a first name, last name and
    // email before a contact is matched or created.
    if ($this->isAnonymous()) {
      if (empty($this->getFirstName()) || empty($this->getLastName()) || empty($this->getEmail())) {
        return [];
      }
      return $this->buildContactParams() + [
        CRM_NYSS_BAO_Integration_Website::CONTACT_SOURCE_OVERRIDE_KEY => CRM_NYSS_BAO_Integration_Website::SOURCE_ANONYMOUS,
        'phone' => $this->getPhone(),
      ];
    }

    if (!empty($this->getFirstName()) || !empty($this->getLastName())) {
      return $this->buildContactParams();
    }
    return [];
  }

  /**
   * Contact params shared by logged-in and anonymous submissions.
   */
  protected function buildContactParams(): array {
    return [
      'web_user_id' => $this->getWebUserId(),
      'first_name' => $this->getFirstName(),
      'last_name' => $this->getLastName(),
      'email' => $this->getEmail(),
      'street_address' => $this->getStreetAddress(),
      'city' => $this->getCity(),
      'state' => $this->getState(),
      'state_province' => $this->getState(),
      'postal_code' => $this->getZipCode(),
      'gender' => $this->getGender(),
      'gender_id' => $this->getGenderId(),
      'birthdate' => (!is_null($this->getDob())) ? $this->getDob()
        ->format('Y-m-d') : NULL,
    ];
  }

  /**
   * Normalizes a webform field name for CONTACT_FORM_FIELD_MAP: lowercase,
   * each run of non-alphanumerics becomes "_", and leading/trailing "_" are
   * trimmed. e.g. "Street Address" -> "street_address".
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public static function normalizeFormFieldName(string $name): string {
    return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
  }

  /**
   * Fills the blank user_info of an anonymous submission from the form
   * values, using CONTACT_FORM_FIELD_MAP. Only empty properties are filled, so
   * the first non-empty value for each property wins. An invalid email or a
   * zip that isn't 5 digits or ZIP+4 is ignored, and the state defaults to
   * DEFAULT_STATE when there is any address information.
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  protected function loadUserInfoFromForm(): void {
    foreach ($this->event_info->form_values as $form_value) {
      if (!is_object($form_value) || !isset($form_value->field) || !is_scalar($form_value->value ?? NULL)) {
        continue;
      }

      $property = self::CONTACT_FORM_FIELD_MAP[self::normalizeFormFieldName((string) $form_value->field)] ?? NULL;
      $value = trim((string) $form_value->value);
      if ($property === NULL || $value === '' || !empty($this->user_info->$property)) {
        continue;
      }

      if ($property === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        continue;
      }

      if ($property === 'zipcode') {
        if (!preg_match('/^(\d{5})(?:-?(\d{4}))?$/', $value, $matches)) {
          continue;
        }
        $value = $matches[1];
        if (!empty($matches[2])) {
          $this->user_info->zipcode_suffix = $matches[2];
        }
      }

      $this->user_info->$property = $value;
    }

    if (empty($this->user_info->state)
      && (!empty($this->user_info->address) || !empty($this->user_info->city) || !empty($this->user_info->zipcode))) {
      $this->user_info->state = self::DEFAULT_STATE;
    }
  }

  /**
   * Checks the stored address via SAGE.
   *
   * @param bool $store when true stores SAGE address corrections in the object
   *   -- changing $this->user_info
   *
   * @return bool true means that SAGE found the address. false means SAGE did
   *   not find the address.
   */
  public function checkAddress(bool $store = FALSE): bool {
    $address = [
      'web_user_id' => $this->getWebUserId(),
      'first_name' => $this->getFirstName(),
      'last_name' => $this->getLastName(),
      'email' => $this->getEmail(),
      'street_address' => $this->getStreetAddress(),
      'city' => $this->getCity(),
      'state' => $this->getState(),
      'postal_code' => $this->getZipCode(),
    ];

    if (!empty($address['state'])) {
      //match params format required by SAGE checkAddress
      $address['state_province'] = $this->getState();
    }

    $result = CRM_Utils_SAGE::checkAddress($address);

    if ($store) {
      $this->setCity($address['city']);
      $this->setState($address['state']);
      $this->setStateProvince($address['state_province']);
      $this->setZipCode($address['postal_code']);
      $this->setZipCodeSuffix($address['postal_code_suffix']);
      $this->setStreetAddress($address['street_address']);
    }

    return $result;
  }

  #[CRM_NYSS_Attribute_IssueRef('18888')]
  protected function cleanUserInfo(): void {
      // NYSS #18888 - strip emojis and BMP symbols from names and address fields
      $this->user_info->first_name = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $this->user_info->first_name ?? '');
      $this->user_info->first_name = preg_replace('/[\x{2600}-\x{27BF}]/u', '', $this->user_info->first_name ?? '');
      $this->user_info->last_name = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $this->user_info->last_name ?? '');
      $this->user_info->last_name = preg_replace('/[\x{2600}-\x{27BF}]/u', '', $this->user_info->last_name ?? '');
      $this->user_info->address = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $this->user_info->address ?? '');
      $this->user_info->address = preg_replace('/[\x{2600}-\x{27BF}]/u', '', $this->user_info->address ?? '');
      $this->user_info->city = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $this->user_info->city ?? '');
      $this->user_info->city = preg_replace('/[\x{2600}-\x{27BF}]/u', '', $this->user_info->city ?? '');
  }

  public function getUserInfo(): object {
    return $this->user_info;
  }

  public function getRawUserInfo(): object {
    return $this->raw_user_info;
  }

  public function getEventInfo(): object {
    return $this->event_info;
  }

  public function setEventInfoAttribute($name, $value): static {
    $this->event_info->$name = $value;
    return $this;
  }

  /**
   * The website user ID, or NULL for anonymous submissions (whose user_info
   * id is 0), so no contact is created with web_user_id 0. NYSS #18128
   */
  public function getWebUserId(): ?int {
    return empty($this->user_info->id) ? NULL : (int) $this->user_info->id;
  }

  /**
   * Anonymous website submissions have no user_id (NULL or 0)
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public function isAnonymous(): bool {
    return empty($this->user_id);
  }

  public function getFirstName(): ?string {
    return $this->user_info->first_name;
  }

  public function getLastName(): ?string {
    return $this->user_info->last_name;
  }

  public function getEmail(): ?string {
    return $this->user_info->email;
  }

  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public function getPhone(): ?string {
    return $this->user_info->phone ?? NULL;
  }

  public function getStreetAddress(): ?string {
    return $this->user_info->address;
  }

  protected function setStreetAddress(string $street_address): void {
    $this->user_info->address = $street_address;
  }

  public function getCity(): ?string {
    return $this->user_info->city;
  }

  protected function setCity(string $city): void {
    $this->user_info->city = $city;
  }

  public function getState(): ?string {
    return $this->user_info->state;
  }

  protected function setState(string $state): void {
    $this->user_info->state = $state;
  }

  public function getZipCode(): ?string {
    return $this->user_info->zipcode;
  }

  protected function setZipCode(string $postal_code): void {
    $this->user_info->zipcode = $postal_code;
  }

  protected function setStateProvince(string $state_province): void {
    $this->user_info->state_province = $state_province;
  }

  public function getZipCodeSuffix(): ?string {
    return $this->user_info->zipcode_suffix;
  }

  protected function setZipCodeSuffix(string $postal_code_suffix): void {
    $this->user_info->zipcode_suffix = $postal_code_suffix;
  }

  public function setGender(CRM_NYSS_BAO_Integration_WebsiteEventData_Gender $gender): void {
    switch ($gender) {
      case CRM_NYSS_BAO_Integration_WebsiteEventData_Gender::FEMALE :
        $this->user_info->gender_id = 1;
        $this->user_info->gender = 'female';
        break;
      case CRM_NYSS_BAO_Integration_WebsiteEventData_Gender::MALE :
        $this->user_info->gender_id = 2;
        $this->user_info->gender = 'male';
        break;
      case CRM_NYSS_BAO_Integration_WebsiteEventData_Gender::OTHER :
        $this->user_info->gender_id = 4;
        $this->user_info->gender = 'other';
        break;
    }
  }

  public function getGender(): ?string {
    return $this->user_info->gender ?? NULL;
  }

  public function getGenderId(): ?int {
    return $this->user_info->gender_id ?? NULL;
  }

  public function setDob(DateTime $dob): void {
    $this->dob = $dob;
  }

  public function getDob(): ?DateTime {
    return $this->dob ?? NULL;
  }

  /**
   * If they have a user id, then we assume they have been verified on the
   * website via email verification.
   *
   * @return bool
   * @deprecated user_is_verified data point will be removed in the future.
   */
  public function getUserIsVerified(): bool {
    return (bool) $this->user_info->id;
  }

  public function getEventType(): string {
    return $this->event_type;
  }

  public function getEventAction(): string {
    return $this->event_action;
  }

  public function getUserDistrict(): CRM_NYSS_BAO_Integration_SenateDistrict {
    return $this->user_district;
  }

  /**
   * The user's senator shortname, or '' when there is no user district
   * (anonymous submissions).
   */
  public function getUserShortname(): string {
    return isset($this->user_district) ? $this->user_district->getShortname() : '';
  }

  public function getTargetDistrict(): CRM_NYSS_BAO_Integration_SenateDistrict {
    return $this->target_district;
  }

  /**
   * The target senator's shortname (the counterpart of getUserShortname()).
   */
  public function getTargetShortname(): string {
    return $this->target_district->getShortname();
  }

  public function getCreatedAt(string $format = 'Y-m-d H:i:s'): string {
    return $this->created_at->format($format);
  }

  public function getCreatedAtAsDateTime(): DateTime {
    return $this->created_at;
  }

}

enum CRM_NYSS_BAO_Integration_WebsiteEventData_Gender {

  case MALE;
  case FEMALE;
  case OTHER;

}