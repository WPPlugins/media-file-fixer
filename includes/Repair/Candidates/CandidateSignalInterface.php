<?php
/**
 * A piece of evidence an integration can add to replacement suggestions.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

defined( 'ABSPATH' ) || exit;

/**
 * Extra evidence for the free plugin's matcher, without replacing it.
 *
 * Registered through the `media_file_fixer_replacement_signals` filter. A signal only ever **adds
 * evidence about a candidate the matcher already found and already judged safe**: it cannot add
 * files to the pool, cannot make an incompatible or missing file suggestable, and cannot turn a
 * suggestion into a repair. That is what keeps an extension from weakening the safety rules — they
 * run before any signal is asked.
 *
 * Ranking stays deterministic: signals are evaluated in key order, their weights are clamped, and
 * ties are broken by attachment ID. A signal must therefore be a pure function of the target and
 * the candidate — no randomness, no clock, no network.
 */
interface CandidateSignalInterface {

	/**
	 * A stable key, `[a-z0-9_]`. A key used by a built-in signal is ignored.
	 *
	 * @return string
	 */
	public function key(): string;

	/**
	 * Ranking weight, 1–100. Built-in weights run from 10 (same upload month) to 100 (same file name).
	 *
	 * @return int
	 */
	public function weight(): int;

	/**
	 * Whether a match on its own identifies the file well enough for a strong match.
	 *
	 * @return bool
	 */
	public function identifies(): bool;

	/**
	 * Whether the candidate shows this evidence.
	 *
	 * @param ReplacementTarget $target    The missing file.
	 * @param CandidateFile     $candidate A safe candidate.
	 * @return bool
	 */
	public function matches( ReplacementTarget $target, CandidateFile $candidate ): bool;

	/**
	 * The reason shown to the person, as a short phrase ("Same product image in WooCommerce").
	 *
	 * @param ReplacementTarget $target    The missing file.
	 * @param CandidateFile     $candidate The candidate.
	 * @return string
	 */
	public function label( ReplacementTarget $target, CandidateFile $candidate ): string;
}
