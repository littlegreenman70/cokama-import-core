<?php
/**
 * Source definition.
 *
 * @package Cokama\Import
 */

namespace Cokama\Import\Model;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Support\Strings;

/**
 * Describes where a table comes from.
 *
 * A source is configuration owned by the plugin; the engine only reads it.
 * Exactly one of path, url or content is used, depending on type.
 */
final class Source {

	/**
	 * Source type constants.
	 */
	const TYPE_XLSX          = 'xlsx';
	const TYPE_XLS           = 'xls';
	const TYPE_ODS           = 'ods';
	const TYPE_CSV           = 'csv';
	const TYPE_JSON          = 'json';
	const TYPE_URL           = 'url';
	const TYPE_GOOGLE_SHEETS = 'google_sheets';
	const TYPE_ONEDRIVE      = 'onedrive';
	const TYPE_DATABASE      = 'database';
	const TYPE_REST          = 'rest';

	/**
	 * Stable source id (used in option and cron names).
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Source type.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * Original file or feed name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Local file path.
	 *
	 * @var string|null
	 */
	private $path;

	/**
	 * Remote URL.
	 *
	 * @var string|null
	 */
	private $url;

	/**
	 * Raw body already fetched by another reader.
	 *
	 * @var string|null
	 */
	private $content;

	/**
	 * Sheet name.
	 *
	 * @var string|null
	 */
	private $sheet;

	/**
	 * Range such as A1:F40.
	 *
	 * @var string|null
	 */
	private $range;

	/**
	 * Extra options (auth headers, json path, csv delimiter).
	 *
	 * @var array<mixed>
	 */
	private $options;

	/**
	 * Bytes consumed by the last fetch.
	 *
	 * @var int
	 */
	private $bytes = 0;

	/**
	 * Build a source.
	 *
	 * @param array<mixed> $args Keys: id, type, name, path, url, content, sheet, range, options.
	 * @throws ImportException When the id or type is unusable.
	 */
	public function __construct( array $args = array() ) {
		$this->id      = isset( $args['id'] ) ? (string) $args['id'] : '';
		$this->type    = isset( $args['type'] ) ? (string) $args['type'] : '';
		$this->name    = isset( $args['name'] ) ? (string) $args['name'] : '';
		$this->path    = isset( $args['path'] ) ? (string) $args['path'] : null;
		$this->url     = isset( $args['url'] ) ? (string) $args['url'] : null;
		$this->content = isset( $args['content'] ) ? (string) $args['content'] : null;
		$this->sheet   = isset( $args['sheet'] ) ? (string) $args['sheet'] : null;
		$this->range   = isset( $args['range'] ) ? (string) $args['range'] : null;
		$this->options = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();

		if ( '' === $this->id ) {
			throw new ImportException( Strings::get( 'A source id is required.' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $this->id ) ) {
			throw new ImportException( Strings::get( 'Source ids may only contain letters, numbers, hyphens and underscores.' ) );
		}
		if ( '' === $this->type ) {
			throw new ImportException( Strings::get( 'A source type is required.' ) );
		}
		if ( '' === $this->name ) {
			$this->name = $this->id;
		}
	}

	/**
	 * Source id.
	 *
	 * @return string
	 */
	public function id() {
		return $this->id;
	}

	/**
	 * Source type.
	 *
	 * @return string
	 */
	public function type() {
		return $this->type;
	}

	/**
	 * Original name.
	 *
	 * @return string
	 */
	public function name() {
		return $this->name;
	}

	/**
	 * Local path, if any.
	 *
	 * @return string|null
	 */
	public function path() {
		return $this->path;
	}

	/**
	 * Remote URL, if any.
	 *
	 * @return string|null
	 */
	public function url() {
		return $this->url;
	}

	/**
	 * Raw body, if already fetched.
	 *
	 * @return string|null
	 */
	public function content() {
		return $this->content;
	}

	/**
	 * Sheet name.
	 *
	 * @return string|null
	 */
	public function sheet() {
		return $this->sheet;
	}

	/**
	 * Range.
	 *
	 * @return string|null
	 */
	public function range() {
		return $this->range;
	}

	/**
	 * Extra options.
	 *
	 * @return array<mixed>
	 */
	public function options() {
		return $this->options;
	}

	/**
	 * Read one extra option.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $fallback Default value.
	 * @return mixed
	 */
	public function option( $key, $fallback = null ) {
		return array_key_exists( $key, $this->options ) ? $this->options[ $key ] : $fallback;
	}

	/**
	 * Bytes consumed by the last fetch.
	 *
	 * @return int
	 */
	public function bytes() {
		return $this->bytes;
	}

	/**
	 * Record bytes consumed.
	 *
	 * @param int $bytes Byte count.
	 * @return void
	 */
	public function set_bytes( $bytes ) {
		$this->bytes = max( 0, (int) $bytes );
	}

	/**
	 * Set the raw body (used by UrlReader before handing off).
	 *
	 * @param string $content Body.
	 * @return void
	 */
	public function set_content( $content ) {
		$this->content = (string) $content;
	}

	/**
	 * Set the sniffed type (used when the extension lies).
	 *
	 * @param string $type One of the TYPE_* constants.
	 * @return void
	 */
	public function set_type( $type ) {
		$this->type = (string) $type;
	}

	/**
	 * Copy of this source with a different raw body and type.
	 *
	 * @param string $content Body.
	 * @param string $type    Sniffed type.
	 * @return Source
	 */
	public function with_content( $content, $type ) {
		$copy          = clone $this;
		$copy->content = (string) $content;
		$copy->type    = (string) $type;
		$copy->bytes   = strlen( (string) $content );

		return $copy;
	}
}
