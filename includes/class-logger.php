<?php

if (! defined('ABSPATH')) {
  exit;
}

/**
 * Log leggero degli ultimi eventi per la diagnostica in admin.
 * Non registra mai token o PII in chiaro (le PII nei payload sono già hashate).
 */
class SWP_ST_Logger
{
  const OPTION = 'swp_st_log';
  const MAX    = 20;

  public function log(array $entry): void
  {
    $entry['time'] = current_time('mysql');

    $log = get_option(self::OPTION, []);
    if (! is_array($log)) {
      $log = [];
    }

    array_unshift($log, $entry);
    $log = array_slice($log, 0, self::MAX);

    update_option(self::OPTION, $log, false);
  }

  public function entries(): array
  {
    $log = get_option(self::OPTION, []);
    return is_array($log) ? $log : [];
  }

  public function clear(): void
  {
    delete_option(self::OPTION);
  }
}
