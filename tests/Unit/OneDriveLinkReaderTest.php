<?php
/**
 * OneDrive and SharePoint link reader tests.
 *
 * @package Cokama\Import\Tests
 */

namespace Cokama\Import\Tests\Unit;

use Cokama\Import\Exception\ImportException;
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\OneDriveLinkReader;
use Cokama\Import\Tests\Unit\Fakes\FakeSequenceHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * @group unit
 */
final class OneDriveLinkReaderTest extends TestCase {

	/**
	 * Share link shapes.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function share_links() {
		return array(
			'1drv short'                 => array( 'https://1drv.ms/x/s!AbCdEfGhIjKlMnOpQrStUvWxYz?e=abcdEF', 'short' ),
			'1drv short with download'   => array( 'https://1drv.ms/x/s!AbCdEfGhIjKlMnOpQrStUvWxYz?e=abcdEF&download=1', 'short' ),
			'1drv short no query'        => array( 'https://1drv.ms/x/s!AbCdEfGhIjKlMnOp', 'short' ),
			'1drv subdomain'             => array( 'https://foo.1drv.ms/x/s!AbCdEfGh', 'short' ),
			'onedrive redir'             => array( 'https://onedrive.live.com/redir?resid=ABC123!456&authkey=!AABBCC', 'onedrive' ),
			'onedrive download'          => array( 'https://onedrive.live.com/download?resid=ABC123!456&authkey=!AABBCC', 'onedrive' ),
			'onedrive root id'           => array( 'https://onedrive.live.com/?cid=ABC123&id=ABC123!456', 'onedrive' ),
			'onedrive www'               => array( 'https://www.onedrive.live.com/redir?resid=ABC123!456', 'onedrive' ),
			'onedrive com'               => array( 'https://onedrive.com/redir?resid=ABC123!456', 'onedrive' ),
			'sharepoint x share link'    => array( 'https://tenant.sharepoint.com/:x:/s/Team/AbCdEf123?e=xyz', 'sharepoint' ),
			'sharepoint personal'        => array( 'https://tenant-my.sharepoint.com/:x:/g/personal/user_tenant_com/AbCdEf123?e=xyz', 'sharepoint' ),
			'sharepoint file path'       => array( 'https://tenant.sharepoint.com/sites/Team/Shared%20Documents/prices.xlsx', 'sharepoint' ),
			'sharepoint modern link'     => array( 'https://tenant.sharepoint.com/:x:/r/sites/Team/_layouts/15/Doc.aspx?sourcedoc=%7B123%7D', 'sharepoint' ),
			'sharepoint cdn'             => array( 'https://tenant.sharepoint.cn/:x:/s/Team/AbCdEf', 'sharepoint' ),
		);
	}

	/**
	 * @dataProvider share_links
	 * @param string $url  URL.
	 * @param string $kind Expected kind.
	 */
	public function test_parse_share_links( $url, $kind ) {
		$parsed = OneDriveLinkReader::parse_link( $url );
		$this->assertSame( $kind, $parsed['kind'] );
		$this->assertStringContainsString( 'download=1', $parsed['direct'] );
	}

	public function test_existing_query_is_preserved_with_single_download_param() {
		$parsed = OneDriveLinkReader::parse_link( 'https://1drv.ms/x/s!AbCd?e=xyz&download=1#frag' );
		$this->assertSame( 'https://1drv.ms/x/s!AbCd?e=xyz&download=1', $parsed['direct'] );
	}

	public function test_shares_api_url_pattern_is_available() {
		$url = 'https://1drv.ms/x/s!AbCd';
		$parsed = OneDriveLinkReader::parse_link( $url );
		$this->assertStringStartsWith( 'https://api.onedrive.com/v1.0/shares/u!', $parsed['shares'] );
		$this->assertStringEndsWith( '/root/content', $parsed['shares'] );
	}

	public function test_bad_host_is_refused() {
		$this->expectException( ImportException::class );
		OneDriveLinkReader::parse_link( 'https://dropbox.com/s/abc/prices.xlsx' );
	}

	public function test_http_link_is_refused() {
		$this->expectException( ImportException::class );
		OneDriveLinkReader::parse_link( 'http://1drv.ms/x/s!AbCd' );
	}

	public function test_shared_csv_is_read() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, "Name,Price\nTea,1.50\n" );
		$source = new Source(
			array(
				'id'   => 'od',
				'type' => Source::TYPE_ONEDRIVE,
				'name' => 'prices',
				'url'  => 'https://1drv.ms/x/s!AbCd?e=xyz',
			)
		);
		$table = ( new OneDriveLinkReader( $client ) )->read( $source, new ReadOptions() );
		$this->assertStringContainsString( 'download=1', $client->gets[0]['url'] );
		$this->assertSame( 2, $table->row_count() );
	}

	public function test_private_link_has_plain_english_message() {
		$client = new FakeSequenceHttpClient();
		$client->queue_get( 200, '<html><body>Sign in to your Microsoft account</body></html>' );
		$source = new Source(
			array(
				'id'   => 'od',
				'type' => Source::TYPE_ONEDRIVE,
				'url'  => 'https://tenant.sharepoint.com/:x:/s/Team/AbCd',
			)
		);
		try {
			( new OneDriveLinkReader( $client ) )->read( $source, new ReadOptions() );
			$this->fail( 'Expected sign-in message.' );
		} catch ( ImportException $exception ) {
			$this->assertSame( "This link needs a Microsoft sign-in. Set the file to 'Anyone with the link can view', or use a CSV export.", $exception->getMessage() );
		}
	}
}
