<?php
/**
 * Import engine exceptions.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Exception;

/**
 * A recoverable import problem: bad file, bad data, refused URL.
 *
 * Messages shown to site owners are plain English. Callers should not
 * include secrets (tokens, headers) in the message.
 */
class ImportException extends \RuntimeException {
}
