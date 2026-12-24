<?php
/**
 * Media received by the webhook (image, audio, video, document) is saved in uploads/whatsapp/{phone}/:
 * the file name has a random part (not just date, time and phone), and an empty index.php in
 * uploads/whatsapp/ and in the phone folder hides the list of phones and files when the server lists
 * directories. Folders created by older versions get the index.php on the next media received.
 *
 * @package 'arraycodes-order-notifications-woocommerce'
 */

namespace ArraycodesOrderNotifications\Tests\WhatsAppResponse;

use ArraycodesOrderNotifications\Tests\TestCase;

/**
 * Class WebhookMediaTest
 */
class WebhookMediaTest extends TestCase {

	const WA_ID = '5511966665555';

	const MEDIA_ID = '1234567890';

	const MEDIA_URL = 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1';

	/**
	 * Base folder of the received media.
	 *
	 * @var string
	 */
	private $base;

	public function setUp(): void {
		parent::setUp();
		$this->ensure_plugin_routes();
		$this->set_credentials();
		// Every request answers this JSON: the media lookup gets the URL, the download gets these bytes.
		$this->mock_http_response( array( 'url' => self::MEDIA_URL ) );
		$this->base = trailingslashit( wp_upload_dir()['basedir'] ) . 'whatsapp/';
		$this->remove_media();
	}

	public function tearDown(): void {
		$this->remove_media();
		parent::tearDown();
	}

	/**
	 * Removes uploads/whatsapp/ (the uploads folder is not rolled back between tests).
	 */
	private function remove_media(): void {
		if ( is_dir( $this->base ) ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->base, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST ) as $file ) {
				$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
			}
			rmdir( $this->base );
		}
	}

	/**
	 * Receives one media message from the customer.
	 *
	 * @param string $type  image | audio | video | document.
	 * @param array  $extra Extra fields of the media object (filename for documents).
	 */
	private function receive( string $type, array $extra = array() ): void {
		$response = $this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type' => $type,
					$type  => array_merge( array( 'id' => self::MEDIA_ID ), $extra ),
				)
			)
		);
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Files saved in the phone folder, except index.php.
	 *
	 * @return string[]
	 */
	private function saved_files(): array {
		$files = glob( $this->base . self::WA_ID . '/*' );
		return array_values( array_map( 'basename', array_diff( $files ? $files : array(), array( $this->base . self::WA_ID . '/index.php' ) ) ) );
	}

	/**
	 * Content of the last message saved for the customer (the media URL).
	 *
	 * @return string
	 */
	private function saved_message(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT message FROM {$wpdb->prefix}notifications_with_whatsapp_messages WHERE wa_id = %s ORDER BY id DESC LIMIT 1", self::WA_ID ) );
	}

	/**
	 * Asserts the empty index.php in uploads/whatsapp/ and in the phone folder.
	 */
	private function assert_folders_are_not_listable(): void {
		foreach ( array( $this->base, $this->base . self::WA_ID . '/' ) as $folder ) {
			$this->assertFileExists( $folder . 'index.php' );
			$this->assertStringNotContainsString( self::WA_ID, file_get_contents( $folder . 'index.php' ) );
		}
	}

	public function test_an_image_gets_a_random_part_in_the_name() {
		$this->receive( 'image', array( 'mime_type' => 'image/jpeg' ) );

		$files = $this->saved_files();
		$this->assertCount( 1, $files );
		$this->assertMatchesRegularExpression( '/^whatsapp_\d{8}_\d{6}_' . self::WA_ID . '_[A-Za-z0-9]{12}\.jpg$/', $files[0] );
		$this->assertSame( trailingslashit( wp_upload_dir()['baseurl'] ) . 'whatsapp/' . self::WA_ID . '/' . $files[0], $this->saved_message() );
		$this->assert_folders_are_not_listable();
	}

	public function test_two_images_in_the_same_second_get_different_names() {
		$this->receive( 'image' );
		$this->receive( 'image' );

		$this->assertCount( 2, $this->saved_files() );
	}

	public function test_a_document_keeps_its_name_at_the_end() {
		// The panel shows the document by its file name.
		$this->receive( 'document', array( 'filename' => 'Contrato.pdf' ) );

		$files = $this->saved_files();
		$this->assertCount( 1, $files );
		$this->assertMatchesRegularExpression( '/^whatsapp_\d{8}_\d{6}_' . self::WA_ID . '_[A-Za-z0-9]{12}_Contrato\.pdf$/', $files[0] );
		$this->assert_folders_are_not_listable();
	}

	public function test_folders_of_older_versions_get_the_index_php() {
		// Saved before this version: phone folder already there, no index.php anywhere.
		wp_mkdir_p( $this->base . self::WA_ID );
		file_put_contents( $this->base . self::WA_ID . '/whatsapp_20260101_120000_' . self::WA_ID . '.jpg', 'old' );

		$this->receive( 'audio' );

		$this->assert_folders_are_not_listable();
		$this->assertCount( 2, $this->saved_files() );
	}

	public function test_an_index_php_already_there_is_kept() {
		wp_mkdir_p( $this->base . self::WA_ID );
		file_put_contents( $this->base . 'index.php', '<?php // Custom.' );

		$this->receive( 'video' );

		$this->assertSame( '<?php // Custom.', file_get_contents( $this->base . 'index.php' ) );
		$this->assert_folders_are_not_listable();
	}

	/**
	 * Requests to Meta for the media: the lookup on the Graph API and the file download.
	 *
	 * @return array[]
	 */
	private function media_requests(): array {
		return array_values(
			array_filter(
				$this->http_requests,
				function ( $request ) {
					return 0 === strpos( $request['url'], 'https://graph.facebook.com/v22.0/' . self::MEDIA_ID ) || self::MEDIA_URL === $request['url'];
				}
			)
		);
	}

	/**
	 * Media IDs that are not a number: path, query string or another object of the Graph API.
	 *
	 * @return array[]
	 */
	public function invalid_media_ids(): array {
		return array(
			'query string' => array( self::MEDIA_ID . '?fields=url' ),
			'path'         => array( self::MEDIA_ID . '/../me' ),
			'letters'      => array( 'abc' ),
			'line break'   => array( self::MEDIA_ID . "\n" ),
			'empty'        => array( '' ),
		);
	}

	/**
	 * @dataProvider invalid_media_ids
	 *
	 * @param string $media_id Media ID sent in the webhook.
	 */
	public function test_a_media_id_that_is_not_a_number_is_not_downloaded( string $media_id ) {
		$response = $this->send_webhook(
			$this->received_message(
				self::WA_ID,
				array(
					'type'  => 'image',
					'image' => array( 'id' => $media_id ),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$graph_requests = array_filter(
			$this->http_requests,
			function ( $request ) {
				return 0 === strpos( $request['url'], 'https://graph.facebook.com/v22.0/' ) && false === strpos( $request['url'], '/messages' );
			}
		);
		$this->assertSame( array(), array_values( $graph_requests ) );
		$this->assertSame( array(), $this->saved_files() );
		$this->assertSame( '', $this->saved_message() );
	}

	public function test_the_file_is_downloaded_refusing_local_and_internal_addresses() {
		$this->receive( 'image' );

		$requests = $this->media_requests();
		$this->assertCount( 2, $requests );
		$this->assertSame( self::MEDIA_URL, $requests[1]['url'] );
		$this->assertTrue( $requests[1]['args']['reject_unsafe_urls'] );
		$this->assertCount( 1, $this->saved_files() );
	}
}
