<?php

use MediaWiki\Api\ApiUsageException;
use MediaWiki\Permissions\Authority;
use MediaWiki\Tests\Api\ApiTestCase;
use MediaWiki\User\UserIdentity;

/**
 * @covers \CommentDeleteAPI
 * @group Comments
 * @group Database
 * @group medium
 */
class CommentDeleteAPITest extends ApiTestCase {
	public function testAnonymousUserCannotDeleteComment() {
		$owner = $this->getMutableTestUser( [], 'Comments owner' )->getUser();
		$commentId = $this->createComment( $owner );
		$anonymous = $this->getServiceContainer()->getUserFactory()->newFromId( 0 );

		try {
			$this->deleteComment( $commentId, $anonymous );
			$this->fail( 'An anonymous user was allowed to delete another user\'s comment.' );
		} catch ( ApiUsageException $e ) {
			$this->assertApiErrorCode( 'comments-delete-permissiondenied', $e );
		}

		$this->assertCommentExists( $commentId );
	}

	public function testNonOwnerCannotDeleteCommentWithOwnCommentRight() {
		$owner = $this->getMutableTestUser( [], 'Comments owner' )->getUser();
		$otherUser = $this->getMutableTestUser( [], 'Comments other user' )->getUser();
		$commentId = $this->createComment( $owner );
		$this->overrideUserPermissions( $otherUser, [ 'comment-delete-own' ] );

		try {
			$this->deleteComment( $commentId, $otherUser );
			$this->fail( 'A non-owner was allowed to delete another user\'s comment.' );
		} catch ( ApiUsageException $e ) {
			$this->assertApiErrorCode( 'comments-delete-permissiondenied', $e );
		}

		$this->assertCommentExists( $commentId );
	}

	public function testOwnerCannotDeleteCommentWithoutOwnCommentRight() {
		$owner = $this->getMutableTestUser( [], 'Comments owner' )->getUser();
		$commentId = $this->createComment( $owner );
		$this->overrideUserPermissions( $owner, [] );

		try {
			$this->deleteComment( $commentId, $owner );
			$this->fail( 'An owner without comment-delete-own was allowed to delete a comment.' );
		} catch ( ApiUsageException $e ) {
			$this->assertApiErrorCode( 'comments-delete-permissiondenied', $e );
		}

		$this->assertCommentExists( $commentId );
	}

	public function testOwnerCanDeleteCommentWithOwnCommentRight() {
		$owner = $this->getMutableTestUser( [], 'Comments owner' )->getUser();
		$commentId = $this->createComment( $owner );
		$this->overrideUserPermissions( $owner, [ 'comment-delete-own' ] );

		$result = $this->deleteComment( $commentId, $owner );

		$this->assertSame( [ 'commentdelete' => [ 'ok' => 'ok' ] ], $result );
		$this->assertCommentMissing( $commentId );
	}

	public function testCommentAdminCanDeleteAnotherUsersComment() {
		$owner = $this->getMutableTestUser( [], 'Comments owner' )->getUser();
		$admin = $this->getMutableTestUser( [], 'Comments admin' )->getUser();
		$commentId = $this->createComment( $owner );
		$this->overrideUserPermissions( $admin, [ 'commentadmin' ] );

		$result = $this->deleteComment( $commentId, $admin );

		$this->assertSame( [ 'commentdelete' => [ 'ok' => 'ok' ] ], $result );
		$this->assertCommentMissing( $commentId );
	}

	private function createComment( UserIdentity $owner ): int {
		$dbw = $this->getDb();
		$actorId = $this->getServiceContainer()->getActorStore()->acquireActorId( $owner, $dbw );
		$dbw->insert(
			'Comments',
			[
				'Comment_Page_ID' => $this->getExistingTestPage()->getId(),
				'Comment_actor' => $actorId,
				'Comment_Text' => 'CommentDeleteAPI authorization test',
				'Comment_Date' => $dbw->timestamp(),
				'Comment_Parent_ID' => 0,
			],
			__METHOD__
		);

		return $dbw->insertId();
	}

	private function deleteComment( int $commentId, Authority $performer ): array {
		[ $result ] = $this->doApiRequestWithToken( [
			'action' => 'commentdelete',
			'commentID' => $commentId,
		], null, $performer );

		return $result;
	}

	private function assertCommentExists( int $commentId ): void {
		$count = $this->getDb()->selectField(
			'Comments',
			'COUNT(*)',
			[ 'CommentID' => $commentId ],
			__METHOD__
		);
		$this->assertSame( 1, (int)$count );
	}

	private function assertCommentMissing( int $commentId ): void {
		$count = $this->getDb()->selectField(
			'Comments',
			'COUNT(*)',
			[ 'CommentID' => $commentId ],
			__METHOD__
		);
		$this->assertSame( 0, (int)$count );
	}
}
