<?php
declare(strict_types = 1);

namespace Civi\Api4;

/**
 * NyssWebAccount entity.
 *
 * Provided by the NYSS: Web Integration extension.
 *
 * @package Civi\Api4
 */
class NyssWebAccount extends Generic\DAOEntity {

  public static function permissions(): array {
    return [
      'meta' => ['access CiviCRM'],
      'get' => ['access CiviCRM', 'view all contacts'],
      'default' => ['administer CiviCRM'],
    ];
  }

}
