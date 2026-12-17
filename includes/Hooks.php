<?php

namespace MediaWiki\Extension\TrendingSearch;

use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

class Hooks {
	public static function onBeforePageDisplay( $out, $skin ): void {
		$config = $out->getConfig();
		$skinName = $skin->getSkinName();
		$skinOptions = $config->get( 'TrendingSearchSkinOptions' )[$skinName] ?? [];
		$legacySelectors = $config->get( 'TrendingSearchSelectors' );
		$inputSelector = $skinOptions['inputSelector'] ?? $legacySelectors[$skinName] ?? '';
		$panelZIndex = $skinOptions['panelZIndex'] ?? null;
		$out->addJsConfigVars( 'wgTrendingSearchSkinOptions', [
			'inputSelector' => is_string( $inputSelector ) ? $inputSelector : '',
			'panelZIndex' => is_int( $panelZIndex ) ? $panelZIndex : null,
		] );
		$out->addModules( 'ext.trendingSearch' );
	}

	public static function onLoadExtensionSchemaUpdates( $updater ): void {
		$type = $updater->getDB()->getType();
		foreach ( [ 'trendingsearch_hits', 'trendingsearch_ranks' ] as $table ) {
			$updater->addExtensionTable( $table, __DIR__ . "/../sql/$type/$table.sql" );
		}
	}

	public static function onSpecialPageBeforeExecute( $special, $subPage ): void {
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

		$title = Title::newFromText( $term );
		if ( !$title || $title->getFragment() !== '' || !$title->inNamespace( NS_MAIN ) || $title->isExternal() ) {
			return;
		}

		$services = MediaWikiServices::getInstance();
		$store = new TrendingSearchStore( $services );
		$pageId = $title->getArticleID();
		if ( !$pageId || !$store->isPublic( $title, $special->getAuthority() ) ) {
			return;
		}

		$timestamp = time();
		DeferredUpdates::addCallableUpdate( static function () use ( $store, $pageId, $timestamp ) {
			$store->record( $pageId, $timestamp );
		} );
	}
}
