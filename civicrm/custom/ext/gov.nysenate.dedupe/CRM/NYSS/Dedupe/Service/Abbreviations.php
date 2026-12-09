<?php
declare(strict_types = 1);
use Civi\Core\Service\AutoService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Caches AddressAbbreviation mappings fetched via APIv4 for fast address normalization.
 *
 * @service nyssdedupe.abbreviations
 */
class CRM_NYSS_Dedupe_Service_Abbreviations extends AutoService implements EventSubscriberInterface {

  private static ?array $abbreviations = NULL;

  public static function getAddressAbbreviations(): array {
    if (!is_array(self::$abbreviations) || !count(self::$abbreviations)) {
      self::$abbreviations = \Civi\Api4\AddressAbbreviation::get(FALSE)
        ->addSelect('raw_value', 'normalized')
        ->execute()
        ->column('normalized', 'raw_value');
    }

    return self::$abbreviations;
  }

  public static function clearCache(): void {
    self::$abbreviations = NULL;
  }

  public static function getSubscribedEvents(): array {
    return [
      '&hook_civicrm_post::AddressAbbreviation' => ['clearCache', 0],
    ];
  }

}
