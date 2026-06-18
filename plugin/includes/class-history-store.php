<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class History_Store {

	public function __construct( private readonly object $db ) {}

	/**
	 * @param array<string, mixed> $row
	 * @return int rows affected (1 on success, 0 on failure) — NOT insert id;
	 *             use $wpdb->insert_id directly if a caller needs the new row id
	 */
	public function insert( array $row ): int {
		$table = $this->db->prefix . 'seoagent_history';
		return (int) $this->db->insert( $table, $row );
	}

	/** @return list<object> */
	public function find_by_post( int $post_id, int $limit, int $cursor ): array {
		$table = $this->db->prefix . 'seoagent_history';
		$sql   = $this->db->prepare(
			"SELECT * FROM {$table} WHERE post_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
			$post_id,
			$limit,
			$cursor
		);
		return (array) $this->db->get_results( $sql );
	}

	/** @return list<object> */
	public function find_by_job( string $job_id, int $limit, int $cursor ): array {
		$table = $this->db->prefix . 'seoagent_history';
		$sql   = $this->db->prepare(
			"SELECT * FROM {$table} WHERE job_id = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
			$job_id,
			$limit,
			$cursor
		);
		return (array) $this->db->get_results( $sql );
	}

	/**
	 * Returns every row for $job_id whose `rolled_back_at` is NULL, ordered by id ASC.
	 * Used by handle_rollback's job-id mode to enumerate writes still in effect.
	 *
	 * @return list<object>
	 */
	public function find_by_job_not_rolled_back( string $job_id ): array {
		$table = $this->db->prefix . 'seoagent_history';
		$sql   = $this->db->prepare(
			"SELECT * FROM {$table} WHERE job_id = %s AND rolled_back_at IS NULL ORDER BY id ASC",
			$job_id
		);
		return (array) $this->db->get_results( $sql );
	}

	/** @return list<object> */
	public function find_by_target( string $target_type, string $target_key, int $limit, int $cursor ): array {
		$table = $this->db->prefix . 'seoagent_history';
		$sql   = $this->db->prepare(
			"SELECT * FROM {$table} WHERE target_type = %s AND target_key = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
			$target_type,
			$target_key,
			$limit,
			$cursor
		);
		return (array) $this->db->get_results( $sql );
	}

	/**
	 * Most-recently-rewritten distinct posts (SEO meta/content writes only).
	 * Ignores schema rows, audit-only targets, and rolled-back writes.
	 *
	 * @return list<object> one row per post_id (its newest qualifying row), newest first
	 */
	public function find_recent_rewrites( int $limit ): array {
		$table = $this->db->prefix . 'seoagent_history';
		$sql   = $this->db->prepare(
			"SELECT post_id, MAX(created_at) AS created_at
			   FROM {$table}
			  WHERE target_type = 'post'
			    AND status = 'applied'
			    AND rolled_back_at IS NULL
			    AND field IN ('title','description','focus_keyword','og_title')
			  GROUP BY post_id
			  ORDER BY created_at DESC
			  LIMIT %d",
			$limit
		);
		return (array) $this->db->get_results( $sql );
	}

	public function get( int $id ): ?object {
		$table = $this->db->prefix . 'seoagent_history';
		$sql   = $this->db->prepare( "SELECT * FROM {$table} WHERE id = %d", $id );
		$row   = $this->db->get_row( $sql );
		return is_object( $row ) ? $row : null;
	}

	public function mark_rolled_back( int $id, string $at ): void {
		$table = $this->db->prefix . 'seoagent_history';
		$this->db->update( $table, array( 'rolled_back_at' => $at ), array( 'id' => $id ) );
	}
}
