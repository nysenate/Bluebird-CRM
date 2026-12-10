<?php
declare(strict_types = 1);

namespace Civi\Api4;

/**
 * NyssWebActivity entity.
 *
 * Provided by the gov.nysenate.webintegration extension.
 *
 * @package Civi\Api4
 */
class NyssWebActivity extends Generic\DAOEntity {

  public static function permissions(): array {
    return [
      'meta' => ['access CiviCRM'],
      'get' => ['access CiviCRM', 'view all contacts'],
      'default' => ['administer CiviCRM'],
    ];
  }

}
