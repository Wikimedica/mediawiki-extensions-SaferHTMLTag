<?php
/**
 * Signs the html tags of existing pages, so that they keep displaying once
 * signatures are enforced ($wgSaferHTMLTagEnforceSignatures).
 *
 * Each page to sign gets a new revision saved as --user, who must hold the
 * edit-html right. With ApprovedRevs, a page whose latest revision is not the
 * approved one is skipped: saving over it as an approver would approve the
 * pending changes along with the signatures. Sign those by hand once the
 * pending changes have been reviewed.
 *
 * Usage:
 *   php maintenance/run.php extensions/SaferHTMLTag/maintenance/signHtmlTags.php --user=Name [--page=Title] [--dry-run]
 *
 * @file
 * @ingroup Extensions
 * @license GPL-2.0-or-later
 */

namespace MediaWiki\Extension\SaferHTMLTag\Maintenance;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\WikitextContent;
use MediaWiki\Extension\SaferHTMLTag\SaferHTMLTag;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;

$IP = getenv( 'MW_INSTALL_PATH' );
if ( $IP === false ) {
	$IP = __DIR__ . '/../../..';
}
require_once "$IP/maintenance/Maintenance.php";

class SignHtmlTags extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->addDescription( 'Sign the html tags of existing pages (SaferHTMLTag).' );
		$this->addOption( 'user', 'Account the signing revisions are saved as (needs the edit-html right)', true, true );
		$this->addOption( 'page', 'Only this page', false, true );
		$this->addOption( 'dry-run', 'List the pages that would be signed, save nothing' );
		$this->requireExtension( 'SaferHTMLTag' );
	}

	public function execute() {
		$services = $this->getServiceContainer();

		$user = $services->getUserFactory()->newFromName( $this->getOption( 'user' ) );
		if ( !$user || !$user->isRegistered() ) {
			$this->fatalError( 'Unknown user: ' . $this->getOption( 'user' ) );
		}
		if ( !SaferHTMLTag::checkUserPermissions( $user ) ) {
			$this->fatalError( $user->getName() . ' does not have the ' . SaferHTMLTag::PERMISSION . ' right.' );
		}
		$dryRun = $this->hasOption( 'dry-run' );

		if ( $this->hasOption( 'page' ) ) {
			$title = Title::newFromText( $this->getOption( 'page' ) );
			if ( !$title || !$title->exists() ) {
				$this->fatalError( 'Unknown page: ' . $this->getOption( 'page' ) );
			}
			$pageIds = [ $title->getArticleID() ];
		} else {
			$pageIds = $this->getReplicaDB()->newSelectQueryBuilder()
				->select( 'page_id' )
				->from( 'page' )
				->where( [ 'page_content_model' => CONTENT_MODEL_WIKITEXT ] )
				->orderBy( 'page_id' )
				->caller( __METHOD__ )
				->fetchFieldValues();
		}

		$revisionLookup = $services->getRevisionLookup();
		$wikiPageFactory = $services->getWikiPageFactory();
		$approvedRevs = class_exists( \ApprovedRevs::class );
		$signed = $skipped = 0;

		foreach ( $pageIds as $pageId ) {
			$revision = $revisionLookup->getRevisionByPageId( (int)$pageId );
			$content = $revision ? $revision->getContent( SlotRecord::MAIN ) : null;
			if ( !$content instanceof WikitextContent ) {
				continue;
			}
			$text = $content->getText();
			if ( !SaferHTMLTag::contentHasHTMLTags( $text ) ) {
				continue;
			}

			$title = Title::newFromPageIdentity( $revision->getPage() );
			$signedText = SaferHTMLTag::signText( $text, $title );
			if ( $signedText === $text ) {
				continue; // Already signed.
			}
			$name = $title->getPrefixedText();

			if ( $approvedRevs && \ApprovedRevs::pageIsApprovable( $title ) ) {
				$approvedId = \ApprovedRevs::getApprovedRevID( $title );
				if ( $approvedId && (int)$approvedId !== $revision->getId() ) {
					$this->output( "SKIP  $name: pending revisions, sign it by hand once they are reviewed\n" );
					$skipped++;
					continue;
				}
			}

			if ( $dryRun ) {
				$this->output( "WOULD SIGN  $name\n" );
				$signed++;
				continue;
			}

			$updater = $wikiPageFactory->newFromTitle( $title )->newPageUpdater( $user );
			$updater->setContent( SlotRecord::MAIN, new WikitextContent( $signedText ) );
			$newRevision = $updater->saveRevision(
				CommentStoreComment::newUnsavedComment( 'Signature des balises html (SaferHTMLTag)' ),
				EDIT_UPDATE | EDIT_MINOR
			);
			if ( !$updater->getStatus()->isOK() ) {
				$this->error( "FAIL  $name: " . $updater->getStatus()->getWikiText( false, false, 'en' ) );
				continue;
			}
			$this->output( "SIGNED  $name" . ( $newRevision ? ' (r' . $newRevision->getId() . ')' : '' ) . "\n" );
			$signed++;
		}

		$this->output( ( $dryRun ? 'Would sign' : 'Signed' ) . " $signed page(s), skipped $skipped.\n" );
	}
}

$maintClass = SignHtmlTags::class;
require_once RUN_MAINTENANCE_IF_MAIN;
