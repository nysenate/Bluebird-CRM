<?php
declare(strict_types = 1);

use CRM_NYSS_WebIntegration_Accumulator_Utils as Utils;

/**
 * Runs the import's queries against data: buildRemoteQuery() on a fake
 * website database, and buildInsertQuery()/buildInsertParams() into a fake
 * local accumulator, the same way import_integration_messages.php does.
 *
 * Both databases are in-memory SQLite, so no MySQL server is needed. The
 * website tables hold only the columns the remote query reads. The local
 * accumulator follows civicrm/scripts/integration/create-integration-db.sql.
 *
 * In every test the max event id is 100, and instance "smith" accepts
 * anonymous webform submissions while "jones" does not.
 */
class CRM_NYSS_WebIntegration_Accumulator_UtilsImportTest extends \PHPUnit\Framework\TestCase {

  private const MAX_EVENT_ID = 100;

  /**
   * created_at for every fixture event (a Unix timestamp on the website), and
   * how it should be stored locally: Eastern time, not UTC
   * (2023-11-14 22:13:20 UTC).
   */
  private const CREATED_AT = 1700000000;
  private const CREATED_AT_STORED = '2023-11-14 17:13:20';

  /**
   * The local database's time zone in these tests (Bluebird's).
   */
  private const LOCAL_TIME_ZONE = 'America/New_York';

  /**
   * Website accumulator events:
   * [id, user_id, target_shortname, user_shortname, event_type, event_action].
   * Anonymous events have user_id 0 or NULL and an empty user_shortname, as
   * the website sends them. Logged-in users' user_shortname is the same as
   * target_shortname.
   */
  private const EVENTS = [
    [99, 0, 'smith', '', 'poll', 'webform'],
    [100, 7, 'smith', 'smith', 'bill', 'aye'],
    [101, 7, 'smith', 'smith', 'bill', 'aye'],
    [102, 8, 'jones', 'jones', 'poll', 'webform'],
    [103, 0, 'smith', '', 'poll', 'webform'],
    [104, NULL, 'smith', '', 'poll', 'webform'],
    [105, 0, 'jones', '', 'poll', 'webform'],
    [106, 0, 'smith', '', 'bill', 'aye'],
    [107, 0, 'smith', '', 'poll', 'aye'],
    [108, 0, 'smith', '', 'senator', 'webform'],
    [109, 7, '', 'smith', 'bill', 'aye'],
  ];

  /**
   * Website profiles of the two logged-in users, keyed by uid, as they should
   * be stored in the local accumulator.
   */
  private const PROFILES = [
    7 => [
      'email_address' => 'alex.rivera@example.org',
      'first_name' => 'Alex',
      'last_name' => 'Rivera',
      'address1' => '12 Elm St',
      'address2' => 'Apt 3',
      'city' => 'Albany',
      'state' => 'NY',
      'zip' => '12207',
      'dob' => '1980-05-01',
      'gender' => 'female',
      'top_issue' => 'Education',
    ],
    8 => [
      'email_address' => 'sam.chen@example.org',
      'first_name' => 'Sam',
      'last_name' => 'Chen',
      'address1' => '400 Main St',
      'address2' => 'Suite 200',
      'city' => 'Buffalo',
      'state' => 'NY',
      'zip' => '14202',
      'dob' => '1975-09-30',
      'gender' => 'male',
      'top_issue' => 'Transportation',
    ],
  ];

  /**
   * Profile columns that should be filled only for logged-in users.
   */
  private const PROFILE_FIELDS = [
    'email_address', 'first_name', 'last_name', 'address1', 'address2',
    'city', 'state', 'zip', 'dob', 'gender',
  ];

  /**
   * Trimmed version of a real anonymous senator contact webform submission.
   */
  private const WEBFORM_EVENT_DATA = '{"user_info":{"id":0,"email":"","first_name":"","last_name":"","address":"","city":"","state":"","zipcode":"","dob":"","gender":""},"event_info":{"form_id":"senator_contact_webform","form_title":"Senator Contact Webform","form_values":[{"field":"first_name","value":"Nate"},{"field":"from_email","value":"nfrank@nysenate.gov"},{"field":"Street Address","value":"Test Street"}]},"request_info":{"url":"\/senators\/smith\/contact","post":{"captcha_sid":"26465063","captcha_token":"XsYx-ScRx"}}}';

  private const BILL_EVENT_DATA = '{"user_info":{"id":7,"email":"alex.rivera@example.org"},"event_info":{"bill_number":"S123","bill_year":"2025"},"request_info":{"url":"\/legislation\/bills\/2025\/S123","referer":"https:\/\/example.org\/"}}';

  private PDO $website_db;

  private PDO $local_db;

  protected function setUp(): void {
    parent::setUp();

    // The website database has no FROM_UNIXTIME(): created_at must not be
    // converted there (it runs in UTC).
    $this->website_db = $this->sqlite();
    $this->createWebsiteTables();

    // MySQL's FROM_UNIXTIME() uses the session time zone; locally that's
    // Bluebird's (Eastern).
    $this->local_db = $this->sqlite();
    $from_unixtime = fn($ts) => ($ts === NULL) ? NULL
      : (new DateTime('@' . (int) $ts))->setTimezone(new DateTimeZone(self::LOCAL_TIME_ZONE))->format('Y-m-d H:i:s');
    if ($this->local_db instanceof \Pdo\Sqlite) {
      $this->local_db->createFunction('FROM_UNIXTIME', $from_unixtime, 1);
    }
    else {
      $this->local_db->sqliteCreateFunction('FROM_UNIXTIME', $from_unixtime, 1);
    }
    $this->createLocalAccumulator();
  }

  // -------------------------------------------------------------------------
  // the remote query
  // -------------------------------------------------------------------------

  public function testRemoteQueryReturnsAnonymousWebformsForOptedInInstances(): void {
    $ids = $this->remoteIds(['smith']);

    $this->assertContains(103, $ids, 'anonymous webform with user_id 0');
    $this->assertContains(104, $ids, 'anonymous webform with user_id NULL');
  }

  public function testRemoteQueryExcludesAnonymousForInstancesNotOptedIn(): void {
    $this->assertNotContains(105, $this->remoteIds(['smith']));

    $ids = $this->remoteIds([]);
    foreach ([103, 104, 105] as $id) {
      $this->assertNotContains($id, $ids, "anonymous event $id with no instances opted in");
    }
    // logged-in events still come through
    $this->assertContains(101, $ids);
    $this->assertContains(102, $ids);
  }

  public function testRemoteQueryOnlyReturnsIdsAboveMaxEventId(): void {
    foreach ([['smith'], []] as $anonymous) {
      $ids = $this->remoteIds($anonymous);
      $this->assertNotContains(99, $ids);
      $this->assertNotContains(100, $ids);
      foreach ($ids as $id) {
        $this->assertGreaterThan(self::MAX_EVENT_ID, $id);
      }
    }
  }

  public function testRemoteQueryReturnsAnonymousOnlyForPollWebform(): void {
    $ids = $this->remoteIds(['smith']);

    $this->assertNotContains(106, $ids, 'anonymous bill/aye');
    $this->assertNotContains(107, $ids, 'anonymous poll/aye');
    $this->assertNotContains(108, $ids, 'anonymous senator/webform');
  }

  public function testRemoteQueryReturnsExactlyTheExpectedEvents(): void {
    $this->assertSame([101, 102, 103, 104], $this->remoteIds(['smith']));
    $this->assertSame([101, 102], $this->remoteIds([]));
  }

  // -------------------------------------------------------------------------
  // the inserted local data
  // -------------------------------------------------------------------------

  public function testInsertedRowsMatchSelection(): void {
    $this->assertSame([101, 102, 103, 104], array_keys($this->runImport(['smith'])));

    $this->local_db->exec('DELETE FROM accumulator');
    $this->assertSame([101, 102], array_keys($this->runImport([])));
  }

  public function testInsertedTargetShortname(): void {
    $rows = $this->runImport(['smith']);

    $this->assertSame('smith', $rows[101]['target_shortname']);
    $this->assertSame('jones', $rows[102]['target_shortname']);
    $this->assertSame('smith', $rows[103]['target_shortname']);
    $this->assertSame('smith', $rows[104]['target_shortname']);
  }

  public function testInsertedUserId(): void {
    $rows = $this->runImport(['smith']);

    $this->assertEquals(7, $rows[101]['user_id']);
    $this->assertEquals(8, $rows[102]['user_id']);
    $this->assertBlank($rows[103]['user_id'], 'anonymous user_id');
    $this->assertBlank($rows[104]['user_id'], 'anonymous user_id');
  }

  public function testInsertedUserShortname(): void {
    $rows = $this->runImport(['smith']);

    $this->assertSame('smith', $rows[101]['user_shortname']);
    $this->assertSame('jones', $rows[102]['user_shortname']);
    $this->assertBlank($rows[103]['user_shortname'], 'anonymous user_shortname');
    $this->assertBlank($rows[104]['user_shortname'], 'anonymous user_shortname');
  }

  public function testInsertedProfileFieldsOnlyForLoggedInUsers(): void {
    $rows = $this->runImport(['smith']);

    foreach ([101 => 7, 102 => 8] as $id => $uid) {
      foreach (self::PROFILE_FIELDS as $field) {
        $this->assertSame(self::PROFILES[$uid][$field], $rows[$id][$field], "event $id $field");
      }
      $this->assertSame(self::PROFILES[$uid]['top_issue'], $rows[$id]['top_issue'], "event $id top_issue");
    }

    foreach ([103, 104] as $id) {
      foreach (self::PROFILE_FIELDS as $field) {
        $this->assertBlank($rows[$id][$field], "anonymous event $id $field");
      }
    }
  }

  public function testAnonymousRowsAreOnlyPollWebform(): void {
    $anonymous_count = 0;
    foreach ($this->runImport(['smith']) as $id => $row) {
      if (!empty($row['user_id'])) {
        continue;
      }
      $anonymous_count++;
      $this->assertSame('poll', $row['event_type'], "anonymous event $id");
      $this->assertSame('webform', $row['event_action'], "anonymous event $id");
    }
    $this->assertSame(2, $anonymous_count);
  }

  public function testInsertedEventDataHasNoRequestInfo(): void {
    $rows = $this->runImport(['smith']);

    foreach ([101 => self::BILL_EVENT_DATA, 103 => self::WEBFORM_EVENT_DATA] as $id => $source) {
      $stored = json_decode($rows[$id]['event_data']);
      $original = json_decode($source);
      $this->assertFalse(property_exists($stored, 'request_info'), "event $id");
      $this->assertEquals($original->user_info, $stored->user_info, "event $id");
      $this->assertEquals($original->event_info, $stored->event_info, "event $id");
    }
  }

  public function testInsertedCreatedAtIsLocalDatetime(): void {
    foreach ($this->runImport(['smith']) as $id => $row) {
      $this->assertSame(self::CREATED_AT_STORED, $row['created_at'], "event $id");
    }
  }

  /**
   * The remote query returns created_at as the website's Unix timestamp,
   * unconverted; the local INSERT converts it.
   */
  public function testRemoteQueryReturnsUnixTimestamp(): void {
    $query = Utils::buildRemoteQuery(self::MAX_EVENT_ID, ['smith']);
    $stmt = $this->website_db->prepare($query['sql']);
    $stmt->execute($query['params']);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $this->assertEquals(self::CREATED_AT, $row['created_at'], "event {$row['id']}");
    }
    $this->assertStringContainsString('FROM_UNIXTIME(:created_at)', Utils::buildInsertQuery());
  }

  public function testRemoteColumnsMatchInsertFields(): void {
    $query = Utils::buildRemoteQuery(self::MAX_EVENT_ID, ['smith']);
    $stmt = $this->website_db->prepare($query['sql']);
    $stmt->execute($query['params']);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $this->assertSame(Utils::ACCUMULATOR_FIELDS, array_keys($row));

    preg_match_all('/:([a-z_0-9]+)/', Utils::buildInsertQuery(), $matches);
    $this->assertSame(array_map(fn($f) => ":$f", $matches[1]), array_keys(Utils::buildInsertParams($row)));
  }

  // -------------------------------------------------------------------------
  // helpers
  // -------------------------------------------------------------------------

  /**
   * Runs the remote query and returns the selected event ids, in id order.
   *
   * @return int[]
   */
  private function remoteIds(array $anonymous_shortnames): array {
    $query = Utils::buildRemoteQuery(self::MAX_EVENT_ID, $anonymous_shortnames);
    $stmt = $this->website_db->prepare($query['sql']);
    $stmt->execute($query['params']);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN, 0));
    sort($ids);
    return $ids;
  }

  /**
   * Copies events the same way import_integration_messages.php does, then
   * returns the local accumulator rows keyed by id.
   */
  private function runImport(array $anonymous_shortnames): array {
    $remote_query = Utils::buildRemoteQuery(self::MAX_EVENT_ID, $anonymous_shortnames);
    $remotestmt = $this->website_db->prepare($remote_query['sql']);
    $remotestmt->execute($remote_query['params']);

    $localstmt = $this->local_db->prepare(Utils::buildInsertQuery());
    while ($row = $remotestmt->fetch(PDO::FETCH_ASSOC)) {
      $localstmt->execute(Utils::buildInsertParams($row));
      $localstmt->closeCursor();
    }
    $remotestmt->closeCursor();

    $rows = [];
    foreach ($this->local_db->query('SELECT * FROM accumulator ORDER BY id', PDO::FETCH_ASSOC) as $row) {
      $rows[(int) $row['id']] = $row;
    }
    return $rows;
  }

  /**
   * Asserts a value is empty the way anonymous events leave it: '', '0', 0
   * or NULL.
   */
  private function assertBlank($value, string $message): void {
    $this->assertContains($value, ['', '0', 0, NULL], $message . ' should be blank, got ' . var_export($value, TRUE));
  }

  private function sqlite(): PDO {
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    if (class_exists(\Pdo\Sqlite::class)) {
      // PHP 8.4+
      return new \Pdo\Sqlite('sqlite::memory:', NULL, NULL, $options);
    }
    return new PDO('sqlite::memory:', NULL, NULL, $options);
  }

  /**
   * The website accumulator and the Drupal user tables the remote query
   * joins, with only the columns it reads, filled with the fixtures above.
   */
  private function createWebsiteTables(): void {
    $db = $this->website_db;
    $db->exec('CREATE TABLE accumulator (id INTEGER PRIMARY KEY, user_id INTEGER, user_is_verified INTEGER,
      target_shortname TEXT, target_district INTEGER, user_shortname TEXT, user_district INTEGER,
      event_type TEXT, event_action TEXT, event_data TEXT, created_at INTEGER)');
    $db->exec('CREATE TABLE users_field_data (uid INTEGER PRIMARY KEY, mail TEXT)');
    $db->exec('CREATE TABLE user__field_first_name (entity_id INTEGER, field_first_name_value TEXT)');
    $db->exec('CREATE TABLE user__field_last_name (entity_id INTEGER, field_last_name_value TEXT)');
    $db->exec('CREATE TABLE user__field_address (entity_id INTEGER, field_address_address_line1 TEXT,
      field_address_address_line2 TEXT, field_address_locality TEXT,
      field_address_administrative_area TEXT, field_address_postal_code TEXT)');
    $db->exec('CREATE TABLE user__field_dateofbirth (entity_id INTEGER, field_dateofbirth_value TEXT)');
    $db->exec('CREATE TABLE user__field_gender_user (entity_id INTEGER, field_gender_user_value TEXT)');
    $db->exec('CREATE TABLE user__field_top_issue (entity_id INTEGER, field_top_issue_target_id INTEGER)');
    $db->exec('CREATE TABLE taxonomy_term_field_data (tid INTEGER PRIMARY KEY, name TEXT)');

    $insert = $db->prepare('INSERT INTO accumulator VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (self::EVENTS as [$id, $user_id, $target_shortname, $user_shortname, $type, $action]) {
      $anonymous = empty($user_id);
      $insert->execute([
        $id, $user_id, $anonymous ? 0 : 1,
        $target_shortname, $target_shortname === '' ? NULL : 46,
        $user_shortname, $anonymous ? NULL : 46,
        $type, $action,
        $anonymous ? self::WEBFORM_EVENT_DATA : self::BILL_EVENT_DATA,
        self::CREATED_AT,
      ]);
    }

    // Drupal's anonymous user (uid 0) has a users_field_data row, but no
    // profile fields.
    $db->exec("INSERT INTO users_field_data VALUES (0, '')");
    $tid = 1;
    foreach (self::PROFILES as $uid => $p) {
      $db->prepare('INSERT INTO users_field_data VALUES (?, ?)')->execute([$uid, $p['email_address']]);
      $db->prepare('INSERT INTO user__field_first_name VALUES (?, ?)')->execute([$uid, $p['first_name']]);
      $db->prepare('INSERT INTO user__field_last_name VALUES (?, ?)')->execute([$uid, $p['last_name']]);
      $db->prepare('INSERT INTO user__field_address VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $p['address1'], $p['address2'], $p['city'], $p['state'], $p['zip']]);
      $db->prepare('INSERT INTO user__field_dateofbirth VALUES (?, ?)')->execute([$uid, $p['dob']]);
      $db->prepare('INSERT INTO user__field_gender_user VALUES (?, ?)')->execute([$uid, $p['gender']]);
      $db->prepare('INSERT INTO taxonomy_term_field_data VALUES (?, ?)')->execute([$tid, $p['top_issue']]);
      $db->prepare('INSERT INTO user__field_top_issue VALUES (?, ?)')->execute([$uid, $tid]);
      $tid++;
    }
  }

  /**
   * The local accumulator, following create-integration-db.sql: same NOT NULL
   * columns and defaults, with CHECK constraints in place of the MySQL enums.
   */
  private function createLocalAccumulator(): void {
    $this->local_db->exec("CREATE TABLE accumulator (
      id INTEGER NOT NULL PRIMARY KEY,
      user_id INTEGER DEFAULT 0,
      user_is_verified INTEGER NOT NULL DEFAULT 0,
      user_district INTEGER DEFAULT NULL,
      user_shortname TEXT DEFAULT '',
      target_district INTEGER DEFAULT NULL,
      target_shortname TEXT DEFAULT '',
      event_type TEXT NOT NULL CHECK (event_type IN ('account', 'bill', 'committee', 'issue', 'poll', 'senator')),
      event_action TEXT NOT NULL CHECK (event_action IN ('aye', 'nay', 'follow', 'unfollow', 'webform', 'created', 'edited', 'comment', 'message')),
      event_data TEXT,
      created_at TEXT DEFAULT NULL,
      email_address TEXT NOT NULL DEFAULT '',
      first_name TEXT DEFAULT NULL,
      last_name TEXT DEFAULT NULL,
      address1 TEXT NOT NULL DEFAULT '',
      address2 TEXT NOT NULL DEFAULT '',
      city TEXT NOT NULL DEFAULT '',
      state TEXT NOT NULL DEFAULT '',
      zip TEXT NOT NULL DEFAULT '',
      dob TEXT DEFAULT NULL,
      gender TEXT DEFAULT NULL,
      top_issue TEXT NOT NULL DEFAULT ''
    )");
  }

}
