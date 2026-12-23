<?php

class CRM_NYSS_BAO_Integration_SenateDistrict {

  /**
   * @var int district number
   */
  protected int $number;

  /**
   * @var string district shortname, which is typically a Senator's last name.
   */
  protected string $shortname; // Senator last name

  /**
   * @var bool whether this district's Bluebird instance accepts anonymous
   * website form submissions (website.allow_anonymous in bluebird.cfg).
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  protected bool $allows_anonymous = FALSE;

  public function __construct(int $number, string $shortname) {
    $this->number = $number;
    $this->shortname = $shortname;
    return $this;
  }

  public function getNumber(): int {
    return $this->number;
  }

  public function setNumber(int $number): CRM_NYSS_BAO_Integration_SenateDistrict {
    $this->number = $number;
    return $this;
  }

  public function getShortname(): string {
    return $this->shortname;
  }

  public function setShortname(string $shortname): CRM_NYSS_BAO_Integration_SenateDistrict {
    $this->shortname = $shortname;
    return $this;
  }

  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public function getAllowsAnonymous(): bool {
    return $this->allows_anonymous;
  }

  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public function setAllowsAnonymous(bool $allows_anonymous): CRM_NYSS_BAO_Integration_SenateDistrict {
    $this->allows_anonymous = $allows_anonymous;
    return $this;
  }

}