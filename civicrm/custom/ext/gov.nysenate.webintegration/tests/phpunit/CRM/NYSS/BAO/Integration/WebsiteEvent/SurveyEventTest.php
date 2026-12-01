<?php
declare(strict_types = 1);

use CRM_NYSS_BAO_Integration_WebsiteEvent_ContactFormEvent as ContactFormEvent;
use CRM_NYSS_BAO_Integration_WebsiteEvent_SurveyEvent as SurveyEvent;
use CRM_NYSS_BAO_Integration_WebsiteEvent_WebFormEvent as WebFormEvent;
use CRM_NYSS_BAO_Integration_WebsiteEventData as WebsiteEventData;
use CRM_NYSS_BAO_Integration_WebsiteEventFactory as WebsiteEventFactory;

/**
 * Pure unit tests (no database) for website webform events (NYSS #18128):
 * the routing rules in WebFormEvent::isDeliverable() and isTargetOnly(),
 * WebsiteEventFactory's choice of ContactFormEvent vs SurveyEvent, each
 * class's activity types, and the WebsiteEventData accessors they rely on.
 * Events are built through the factory, as process.php does.
 *
 * The routing matrix, for an event that targets "smith":
 * - smith constituent, smith contact form     -> delivered
 * - jones constituent, smith contact form     -> delivered (target_only)
 * - anonymous, smith contact form             -> delivered only if smith allows anonymous
 * - smith constituent, smith questionnaire    -> delivered
 * - jones constituent, smith questionnaire    -> dropped (user/target mismatch)
 * - anonymous, smith questionnaire            -> dropped (user/target mismatch)
 */
class CRM_NYSS_BAO_Integration_WebsiteEvent_SurveyEventTest extends \PHPUnit\Framework\TestCase {

  private const TARGET = 'smith';

  private const TARGET_DISTRICT = 1;

  private const OTHER = 'jones';

  private const OTHER_DISTRICT = 2;

  /**
   * One row per cell of the routing matrix, each checked with the target
   * instance allowing and not allowing anonymous submissions.
   *
   * @return array [user ('target'|'other'|'anonymous'), event_info,
   *   expected when anonymous not allowed, expected when allowed]
   */
  public function matrixProvider(): array {
    $contact_form = ['form_id' => 'senator_contact_webform', 'target_only' => TRUE];
    $questionnaire = ['form_id' => 'questionnaire_123'];
    return [
      'own senator, contact form' => ['target', $contact_form, TRUE, TRUE],
      'other senator, contact form' => ['other', $contact_form, TRUE, TRUE],
      'anonymous, contact form' => ['anonymous', $contact_form, FALSE, TRUE],
      'own senator, questionnaire' => ['target', $questionnaire, TRUE, TRUE],
      'other senator, questionnaire' => ['other', $questionnaire, FALSE, FALSE],
      'anonymous, questionnaire' => ['anonymous', $questionnaire, FALSE, FALSE],
    ];
  }

  /**
   * @dataProvider matrixProvider
   */
  public function testRoutingMatrix(string $user, array $event_info, bool $expected_without_anonymous, bool $expected_with_anonymous): void {
    $event = $this->makeEvent($this->userColumns($user), $event_info);

    $this->assertSame($expected_without_anonymous, $this->isDeliverable($event, FALSE), 'instance does not allow anonymous');
    $this->assertSame($expected_with_anonymous, $this->isDeliverable($event, TRUE), 'instance allows anonymous');
  }

  /**
   * Without target_only, even the senator contact form is treated as a
   * questionnaire: there is no form_id list.
   */
  public function testContactFormWithoutTargetOnlyIsTreatedAsQuestionnaire(): void {
    foreach ([['target_only' => FALSE], ['target_only' => 0], ['target_only' => ''], []] as $flag) {
      $event_info = ['form_id' => 'senator_contact_webform'] + $flag;

      $this->assertFalse($this->isDeliverable($this->makeEvent($this->userColumns('other'), $event_info), TRUE));
      $this->assertFalse($this->isDeliverable($this->makeEvent($this->userColumns('anonymous'), $event_info), TRUE));
      $this->assertTrue($this->isDeliverable($this->makeEvent($this->userColumns('target'), $event_info), FALSE));
    }
  }

  /**
   * target_only is the only signal, whatever the form_id.
   */
  public function testAnyFormWithTargetOnlyAllowsAnonymous(): void {
    $event = $this->makeEvent($this->userColumns('anonymous'), ['form_id' => 'some_other_form', 'target_only' => TRUE]);

    $this->assertTrue($event->isTargetOnly());
    $this->assertTrue($this->isDeliverable($event, TRUE));
  }

  public function targetOnlyValueProvider(): array {
    return [
      'true' => [TRUE, TRUE],
      'int 1' => [1, TRUE],
      'string "1"' => ['1', TRUE],
      'string "true"' => ['true', TRUE],
      'string "yes"' => ['yes', TRUE],
      'false' => [FALSE, FALSE],
      'int 0' => [0, FALSE],
      'string "0"' => ['0', FALSE],
      'string "false"' => ['false', FALSE],
      'empty string' => ['', FALSE],
      'null' => [NULL, FALSE],
    ];
  }

  /**
   * @dataProvider targetOnlyValueProvider
   */
  public function testIsTargetOnlyReadsTargetOnly(mixed $value, bool $expected): void {
    $event = $this->makeEvent($this->userColumns('anonymous'), ['form_id' => 'senator_contact_webform', 'target_only' => $value]);

    $this->assertSame($expected, $event->isTargetOnly());
  }

  public function testIsTargetOnlyIsFalseWhenTargetOnlyIsMissing(): void {
    $event = $this->makeEvent($this->userColumns('target'), ['form_id' => 'questionnaire_123']);

    $this->assertFalse($event->isTargetOnly());
  }

  /**
   * Anonymous is decided by the accumulator's user_id column: 0 on real
   * anonymous submissions (the column default), but NULL (and the string '0'
   * a DAO returns) count too.
   */
  public function testAnonymousUserIdVariants(): void {
    $contact_form = ['form_id' => 'senator_contact_webform', 'target_only' => TRUE];
    foreach (['user_id 0' => 0, 'user_id "0"' => '0', 'user_id null' => NULL] as $label => $user_id) {
      $event = $this->makeEvent(['user_id' => $user_id] + $this->userColumns('anonymous'), $contact_form);

      $this->assertTrue($event->getEventData()->isAnonymous(), $label);
      $this->assertFalse($this->isDeliverable($event, FALSE), $label);
      $this->assertTrue($this->isDeliverable($event, TRUE), $label);
    }
  }

  /**
   * A logged-in user whose user_shortname is blank (no district on the
   * website) is not "their own senator" for anyone, so only a target_only
   * form reaches the target.
   */
  public function testLoggedInUserWithoutDistrict(): void {
    $columns = ['user_shortname' => '', 'user_district' => 0];

    $this->assertFalse($this->isDeliverable($this->makeEvent($columns, ['form_id' => 'questionnaire_123']), TRUE));
    $this->assertTrue($this->isDeliverable($this->makeEvent($columns, ['form_id' => 'senator_contact_webform', 'target_only' => TRUE]), FALSE));
  }

  /**
   * A target district allows anonymous submissions only when process.php
   * says so, so an anonymous contact form is dropped by default.
   */
  public function testTargetDistrictDisallowsAnonymousByDefault(): void {
    $event = $this->makeEvent($this->userColumns('anonymous'), ['form_id' => 'senator_contact_webform', 'target_only' => TRUE]);

    $this->assertFalse($event->getEventData()->getTargetDistrict()->getAllowsAnonymous());
    $this->assertFalse($event->isDeliverable(self::TARGET));
  }

  /**
   * Nothing is delivered to an instance other than the event's target, even
   * events that would be delivered to the target itself.
   *
   * @dataProvider matrixProvider
   */
  public function testNeverDeliveredToAnotherInstance(string $user, array $event_info): void {
    $event = $this->makeEvent($this->userColumns($user), $event_info);

    $this->assertFalse($this->isDeliverable($event, FALSE, self::OTHER), 'instance does not allow anonymous');
    $this->assertFalse($this->isDeliverable($event, TRUE, self::OTHER), 'instance allows anonymous');
  }

  // -------------------------------------------------------------------------
  // WebsiteEventData accessors
  // -------------------------------------------------------------------------

  public function testUserShortnameIsBlankForAnonymous(): void {
    $data = $this->makeEventData($this->userColumns('anonymous'), ['form_id' => 'questionnaire_123']);

    $this->assertTrue($data->isAnonymous());
    $this->assertSame('', $data->getUserShortname());
  }

  /**
   * isAnonymous() follows the accumulator's user_id column, not user_info->id.
   */
  public function testIsAnonymousUsesUserIdColumn(): void {
    $columns = $this->userColumns('other');

    $this->assertFalse($this->makeEventData($columns, [], ['id' => 0])->isAnonymous());
    $this->assertTrue($this->makeEventData(['user_id' => 0] + $columns, [], ['id' => 42])->isAnonymous());
  }

  public function testUserShortnameForLoggedInUser(): void {
    $data = $this->makeEventData($this->userColumns('other'), ['form_id' => 'questionnaire_123']);

    $this->assertFalse($data->isAnonymous());
    $this->assertSame(self::OTHER, $data->getUserShortname());
  }

  // -------------------------------------------------------------------------
  // WebsiteEventFactory: ContactFormEvent vs SurveyEvent
  // -------------------------------------------------------------------------

  /**
   * target_only webforms are contact forms; everything else is a survey.
   *
   * @dataProvider targetOnlyValueProvider
   */
  public function testFactoryPicksClassByTargetOnly(mixed $value, bool $is_contact_form): void {
    $event = $this->makeEvent($this->userColumns('target'), ['form_id' => 'some_form', 'target_only' => $value]);

    $this->assertInstanceOf($is_contact_form ? ContactFormEvent::class : SurveyEvent::class, $event);
  }

  public function testFactoryPicksSurveyWithoutTargetOnly(): void {
    $this->assertInstanceOf(SurveyEvent::class, $this->makeEvent($this->userColumns('target'), ['form_id' => 'questionnaire_123']));
  }

  public function testContactFormActivityTypes(): void {
    $event = $this->makeEvent($this->userColumns('anonymous'), ['form_id' => 'senator_contact_webform', 'target_only' => TRUE]);

    $this->assertSame('website_contact_form', $event->getActivityTypeName());
    $this->assertSame('Contact Form', $event->getEventDescription());
  }

  public function testSurveyActivityTypes(): void {
    $event = $this->makeEvent($this->userColumns('target'), ['form_id' => 'questionnaire_123']);

    $this->assertSame('Website Survey', $event->getActivityTypeName());
    $this->assertSame('Survey', $event->getEventDescription());
  }

  /**
   * Each event keeps its own activity type, whatever was built after it.
   */
  public function testActivityTypeIsPerEvent(): void {
    $survey = $this->makeEvent($this->userColumns('target'), ['form_id' => 'questionnaire_123']);
    $contact_form = $this->makeEvent($this->userColumns('target'), ['form_id' => 'senator_contact_webform', 'target_only' => TRUE]);

    $this->assertSame('Website Survey', $survey->getActivityTypeName());
    $this->assertSame('website_contact_form', $contact_form->getActivityTypeName());
  }

  // -------------------------------------------------------------------------
  // helpers
  // -------------------------------------------------------------------------

  /**
   * Accumulator user columns for a logged-in constituent of the target
   * senator, of another senator, or an anonymous submission.
   */
  private function userColumns(string $user): array {
    return match ($user) {
      'target' => ['user_shortname' => self::TARGET, 'user_district' => self::TARGET_DISTRICT],
      'other' => ['user_shortname' => self::OTHER, 'user_district' => self::OTHER_DISTRICT],
      'anonymous' => ['user_id' => 0, 'user_shortname' => '', 'user_district' => 0],
    };
  }

  /**
   * Sets the target district's allows_anonymous flag (as process.php does),
   * then asks the event whether it is deliverable to $instance_shortname (the
   * instance being processed; the target, smith, unless given).
   */
  private function isDeliverable(WebFormEvent $event, bool $target_allows_anonymous, string $instance_shortname = self::TARGET): bool {
    $event->getEventData()->getTargetDistrict()->setAllowsAnonymous($target_allows_anonymous);
    return $event->isDeliverable($instance_shortname);
  }

  /**
   * Builds the event through WebsiteEventFactory, as process.php does.
   */
  private function makeEvent(array $columns, array $event_info, ?array $user_info = NULL): WebFormEvent {
    return WebsiteEventFactory::create($this->makeEventData($columns, $event_info, $user_info));
  }

  /**
   * Builds WebsiteEventData from a fake accumulator row targeting smith.
   * Anonymous rows (user_id 0) get a blank user_info with id 0 unless
   * $user_info is given.
   */
  private function makeEventData(array $columns, array $event_info, ?array $user_info = NULL): WebsiteEventData {
    $columns += [
      'user_id' => 42,
      'target_shortname' => self::TARGET,
      'target_district' => self::TARGET_DISTRICT,
      'event_type' => 'poll',
      'event_action' => 'webform',
      'created_at' => '2026-11-01 12:00:00',
    ];
    $user_info ??= empty($columns['user_id'])
      ? ['id' => 0, 'email' => '', 'first_name' => '', 'last_name' => '']
      : ['id' => $columns['user_id'], 'email' => 'user@example.org', 'first_name' => 'Pat', 'last_name' => 'Doe'];
    $event_info += ['form_title' => 'Test Form', 'form_values' => []];
    $columns['event_data'] = json_encode(['user_info' => (object) $user_info, 'event_info' => $event_info]);

    // WebsiteEventData takes a CRM_Core_DAO row; skip the DAO constructor so
    // no database is needed.
    $row = new class extends CRM_Core_DAO {

      public function __construct() {}

    };
    foreach ($columns as $column => $value) {
      $row->$column = $value;
    }
    return new WebsiteEventData($row);
  }

}
