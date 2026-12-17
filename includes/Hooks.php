<?php

namespace MediaWiki\Extension\TrendingSearch;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Installer\DatabaseUpdater;
use MediaWiki\Output\Hook\BeforePageDisplayHook;
use MediaWiki\Permissions\Authority;
use MediaWiki\SpecialPage\Hook\SpecialPageBeforeExecuteHook;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\Options\UserOptionsLookup;
use MediaWiki\User\UserFactory;

class Hooks implements BeforePageDisplayHook, SpecialPageBeforeExecuteHook {
	public function __construct(
		private readonly TrendingSearchStore $store,
		private readonly TitleFactory $titleFactory,
		private readonly UserOptionsLookup $userOptionsLookup,
		private readonly UserFactory $userFactory,
	) {
	}

	public function onBeforePageDisplay( $out, $skin ): void {
		$config = $out->getConfig();
		$skinName = $skin->getSkinName();
		$skinOptions = $config->get( 'TrendingSearchSkinOptions' )[$skinName] ?? [];
		$legacySelectors = $config->get( 'TrendingSearchSelectors' );
		$inputSelector = $skinOptions['inputSelector'] ?? $legacySelectors[$skinName] ?? '';
		$panelZIndex = $skinOptions['panelZIndex'] ?? null;
		$colorScheme = $skinName === 'liberty'
			? $this->userOptionsLookup->getOption( $out->getAuthority()->getUser(), 'liberty-dark' )
			: null;
		$out->addJsConfigVars( 'wgTrendingSearchSkinOptions', [
			'inputSelector' => is_string( $inputSelector ) ? $inputSelector : '',
			'panelZIndex' => is_int( $panelZIndex ) ? $panelZIndex : null,
			'colorScheme' => in_array( $colorScheme, [ 'dark', 'light' ], true ) ? $colorScheme : null,
		] );
		$out->addModules( 'ext.trendingSearch' );

		$request = $out->getRequest();
		if ( !$out->isArticle() || $out->getRevisionId() <= 0 || $out->getActionName() !== 'view'
			|| $request->getMethod() !== 'GET' || $request->getCheck( 'diff' ) || $request->getCheck( 'oldid' )
		) {
			return;
		}

		$this->recordPageHit( $out->getTitle(), $out->getAuthority(), TrendingSearchStore::SOURCE_VIEWS );
	}

	public static function onLoadExtensionSchemaUpdates( DatabaseUpdater $updater ): void {
		$type = $updater->getDB()->getType();
		foreach ( [ 'trendingsearch_hits', 'trendingsearch_ranks', 'trendingsearch_views' ] as $table ) {
			$updater->addExtensionTable( $table, __DIR__ . "/../sql/$type/$table.sql" );
		}
	}

	public function onSpecialPageBeforeExecute( $special, $subPage ): void {
		if ( $special->getName() !== 'Search' ) {
			return;
		}

		$request = $special->getRequest();
		if ( $request->getInt( 'offset' ) > 0 ) {
			return;
		}

		$term = trim( str_replace( "\n", ' ', $request->getText( 'search' ) ) );
		if ( $term === '' || strlen( $term ) > 255 ) {
			return;
		}

		$title = $this->titleFactory->newFromText( $term );
		if ( !$title || $title->getFragment() !== '' || $title->isExternal() ) {
			return;
		}

		$this->recordPageHit( $title, $special->getAuthority(), TrendingSearchStore::SOURCE_SEARCHES );
	}

	private function recordPageHit( ?Title $title, Authority $viewer, string $source ): void {
		if ( !$title || !$title->inNamespace( NS_MAIN )
			|| $this->userFactory->newFromUserIdentity( $viewer->getUser() )->isBot()
		) {
			return;
		}
		$pageId = $title->getArticleID();
		if ( !$pageId || !$this->store->isPublic( $title, $viewer ) ) {
			return;
		}

		$timestamp = time();
		DeferredUpdates::addCallableUpdate( fn () => $this->store->record( $pageId, $timestamp, $source ) );
	}
}
