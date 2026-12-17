<?php

namespace MediaWiki\Extension\TrendingSearch;

use MediaWiki\MediaWikiServices;
use MediaWiki\Permissions\Authority;
use MediaWiki\Title\Title;
use Wikimedia\Rdbms\IDatabase;
use Wikimedia\Rdbms\SelectQueryBuilder;

class TrendingSearchStore {
	public const SOURCE_SEARCHES = 'searches';
	public const SOURCE_VIEWS = 'views';

	private const HIT_TABLES = [
		self::SOURCE_SEARCHES => 'trendingsearch_hits',
		self::SOURCE_VIEWS => 'trendingsearch_views',
	];
	private const MAX_WINDOW = 604800;

	private readonly Authority $anonymous;

	public function __construct( private readonly MediaWikiServices $services ) {
		$this->anonymous = $services->getUserFactory()->newAnonymous();
	}

	public function isPublic( Title $title, Authority $viewer ): bool {
		return $title->inNamespace( NS_MAIN )
			&& $this->anonymous->definitelyCan( 'read', $title )
			&& $viewer->definitelyCan( 'read', $title );
	}

	public function record( int $pageId, int $timestamp, string $source = self::SOURCE_SEARCHES ): void {
		if ( $this->services->getReadOnlyMode()->isReadOnly() ) {
			return;
		}

		$db = $this->services->getConnectionProvider()->getPrimaryDatabase();
		$key = [ 'tsh_time' => $timestamp, 'tsh_page' => $pageId ];
		$table = self::HIT_TABLES[$source];
		$db->newInsertQueryBuilder()
			->insertInto( $table )
			->row( $key + [ 'tsh_count' => 1 ] )
			->ignore()
			->caller( __METHOD__ )
			->execute();
		if ( !$db->affectedRows() ) {
			$db->newUpdateQueryBuilder()
				->update( $table )
				->set( 'tsh_count = tsh_count + 1' )
				->where( $key )
				->caller( __METHOD__ )
				->execute();
		}
	}

	public function getRanking( Authority $viewer ): array {
		$config = $this->services->getMainConfig();
		$interval = max( 1, min( 3600, (int)$config->get( 'TrendingSearchRefreshSeconds' ) ) );
		$window = max( 1, min( self::MAX_WINDOW, (int)$config->get( 'TrendingSearchWindowSeconds' ) ) );
		$minHits = max( 1, (int)$config->get( 'TrendingSearchMinHits' ) );
		$limit = max( 1, min( 50, (int)$config->get( 'TrendingSearchLimit' ) ) );
		$source = $config->get( 'TrendingSearchRankingSource' ) === self::SOURCE_SEARCHES
			? self::SOURCE_SEARCHES
			: self::SOURCE_VIEWS;
		$now = time();
		$period = $now - $now % $interval;
		$ranking = [ 'terms' => [], 'refreshIn' => $period + $interval - $now, 'source' => $source ];
		if ( !$this->services->getPermissionManager()->userHasRight( $this->anonymous->getUser(), 'read' ) ) {
			return $ranking;
		}

		$db = $this->services->getConnectionProvider()->getPrimaryDatabase();
		$profile = hash( 'sha256', "$source/$interval/$window/$minHits/$limit" );
		$pageIds = $this->getPageIds( $db, $period, $profile, $window, $minHits, $limit, self::HIT_TABLES[$source] );
		if ( !$pageIds ) {
			return $ranking;
		}

		$rows = $db->newSelectQueryBuilder()
			->select( [ 'page_id', 'page_title' ] )
			->from( 'page' )
			->where( [ 'page_id' => $pageIds, 'page_namespace' => NS_MAIN ] )
			->caller( __METHOD__ )
			->fetchResultSet();
		$titles = [];
		$titleFactory = $this->services->getTitleFactory();
		foreach ( $rows as $row ) {
			$title = $titleFactory->makeTitle( NS_MAIN, $row->page_title );
			if ( $this->isPublic( $title, $viewer ) ) {
				$titles[(int)$row->page_id] = $title->getText();
			}
		}
		foreach ( $pageIds as $pageId ) {
			if ( isset( $titles[$pageId] ) ) {
				$ranking['terms'][] = $titles[$pageId];
				if ( count( $ranking['terms'] ) === $limit ) {
					break;
				}
			}
		}

		return $ranking;
	}

	private function getPageIds(
		IDatabase $db, int $period, string $profile, int $window, int $minHits, int $limit, string $hitTable
	): array {
		$key = [ 'tsr_period' => $period, 'tsr_profile' => $profile ];
		$cacheQuery = $db->newSelectQueryBuilder()
			->select( 'tsr_page_ids' )
			->from( 'trendingsearch_ranks' )
			->where( $key )
			->caller( __METHOD__ );
		$cachedIds = ( clone $cacheQuery )->fetchField();
		if ( $cachedIds !== false ) {
			return json_decode( $cachedIds, true ) ?? [];
		}

		$rows = $db->newSelectQueryBuilder()
			->select( [ 'tsh_page', 'hits' => 'SUM(tsh_count)' ] )
			->from( $hitTable )
			->join( 'page', null, 'page_id = tsh_page' )
			->where( [ 'page_namespace' => NS_MAIN ] )
			->andWhere( $db->expr( 'tsh_time', '>=', $period - $window ) )
			->andWhere( $db->expr( 'tsh_time', '<', $period ) )
			->groupBy( 'tsh_page' )
			->having( 'SUM(tsh_count) >= ' . $minHits )
			->orderBy( 'hits', SelectQueryBuilder::SORT_DESC )
			->orderBy( 'tsh_page', SelectQueryBuilder::SORT_ASC )
			->limit( $limit * 3 )
			->caller( __METHOD__ )
			->fetchResultSet();
		$pageIds = [];
		foreach ( $rows as $row ) {
			$pageIds[] = (int)$row->tsh_page;
		}

		if ( !$this->services->getReadOnlyMode()->isReadOnly() ) {
			$db->newInsertQueryBuilder()
				->insertInto( 'trendingsearch_ranks' )
				->row( $key + [ 'tsr_page_ids' => json_encode( $pageIds, JSON_THROW_ON_ERROR ) ] )
				->ignore()
				->caller( __METHOD__ )
				->execute();
			if ( !$db->affectedRows() ) {
				// Another request published the ranking while this request calculated it.
				return json_decode( $cacheQuery->forUpdate()->fetchField(), true ) ?? [];
			}
			$db->newDeleteQueryBuilder()
				->deleteFrom( 'trendingsearch_ranks' )
				->where( $db->expr( 'tsr_period', '<', $period - 3600 ) )
				->caller( __METHOD__ )
				->execute();
			foreach ( self::HIT_TABLES as $table ) {
				$db->newDeleteQueryBuilder()
					->deleteFrom( $table )
					->where( $db->expr( 'tsh_time', '<', $period - self::MAX_WINDOW ) )
					->caller( __METHOD__ )
					->execute();
			}
		}

		return $pageIds;
	}
}
