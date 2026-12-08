<?php
/**
 * One place for every input rule in the system (names, contact numbers, emails, room numbers, search).
 * The browser applies the same rules while typing (assets/js/input-rules.js), but the server
 * ALWAYS re-checks them here, because the browser can never be trusted.
 *
 * Usage:
 *   require_once __DIR__ . '/../config/format.php';
 *   $first = clean_name($_POST['first_name'] ?? '');       // tidy + Title Case
 *   if ($err = name_error($first, 'First name')) { ... }   // null when the value is fine
 */

const NAME_MIN_LEN   = 2;    // characters
const NAME_MAX_LEN   = 50;   // characters per name field
const NAME_MAX_WORDS = 4;    // words per name field ("Maria Luisa De La Cruz" is the longest allowed)
const EMAIL_MAX_LEN  = 100;
const ROOM_MAX_LEN   = 20;
const ROOM_MAX_WORDS = 3;
const SEARCH_MAX_LEN = 100;

/**
 * A name is made of words separated by single spaces. Inside a word, an apostrophe, period or hyphen
 * must sit BETWEEN letters (O'Neil, Mary-Ann, St.John); a word may end with one period (Jr.).
 * Digits and every other symbol are rejected. (No nested quantifiers, so it cannot hang on bad input.)
 */
const NAME_REGEX = '/^[\p{L}\p{M}]+(?:[.\'\-][\p{L}\p{M}]+)*\.?(?: [\p{L}\p{M}]+(?:[.\'\-][\p{L}\p{M}]+)*\.?)*$/u';

/** Removes invisible/control characters and collapses any run of whitespace into one space. */
function squish(?string $raw): string
{
    $s = (string) $raw;
    $s = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $s) ?? '';
    $s = preg_replace('/\s+/u', ' ', $s) ?? '';
    return trim($s);
}

/**
 * "jOSE   dela cruz" -> "Jose Dela Cruz". Words that are ALL upper or ALL lower case are capitalised;
 * words with deliberate mixed case (McDonald, DeLeon) are left exactly as typed.
 */
function title_case_name(string $s): string
{
    $words = explode(' ', $s);
    foreach ($words as &$w) {
        $parts = preg_split('/([.\'\-])/u', $w, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as &$p) {
            if ($p === '' || !preg_match('/^[\p{L}\p{M}]+$/u', $p)) {
                continue;
            }
            if ($p === mb_strtoupper($p) || $p === mb_strtolower($p)) {
                $p = mb_strtoupper(mb_substr($p, 0, 1)) . mb_strtolower(mb_substr($p, 1));
            }
        }
        unset($p);
        $w = implode('', $parts);
    }
    unset($w);
    return implode(' ', $words);
}

/** Tidies a name the way the form does: curly quotes -> ', spaces collapsed, Title Case. */
function clean_name(?string $raw): string
{
    $s = str_replace(["\u{2018}", "\u{2019}", '`'], "'", (string) $raw);
    return title_case_name(squish($s));
}

/** Returns an error message, or null when the (already cleaned) name is valid. */
function name_error(string $clean, string $label = 'Name'): ?string
{
    if ($clean === '') {
        return "{$label} is required.";
    }
    if (mb_strlen($clean) < NAME_MIN_LEN) {
        return "{$label} must be at least " . NAME_MIN_LEN . ' characters.';
    }
    if (mb_strlen($clean) > NAME_MAX_LEN) {
        return "{$label} must be " . NAME_MAX_LEN . ' characters or fewer.';
    }
    if (count(explode(' ', $clean)) > NAME_MAX_WORDS) {
        return "{$label} can have at most " . NAME_MAX_WORDS . ' words.';
    }
    if (!preg_match(NAME_REGEX, $clean)) {
        return "{$label} can only contain letters, spaces, apostrophes, periods and hyphens (no numbers or repeated symbols).";
    }
    return null;
}

/** Digits only. "+63 912 345 6789" becomes 09123456789. */
function clean_phone(?string $raw): string
{
    $d = preg_replace('/\D+/', '', (string) $raw) ?? '';
    if (strlen($d) === 12 && str_starts_with($d, '63')) {
        $d = '0' . substr($d, 2);
    }
    return $d;
}

function phone_error(string $clean): ?string
{
    if ($clean === '') {
        return 'Contact number is required.';
    }
    return preg_match('/^09\d{9}$/', $clean) ? null : 'Enter a valid 11-digit contact number starting with 09.';
}

function clean_email(?string $raw): string
{
    return strtolower(trim((string) $raw));
}

function email_error(string $clean): ?string
{
    if ($clean === '') {
        return 'Email address is required.';
    }
    if (strlen($clean) > EMAIL_MAX_LEN || !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address (up to ' . EMAIL_MAX_LEN . ' characters).';
    }
    return null;
}

/** "  rm  101-a " -> "RM 101-A" */
function clean_room(?string $raw): string
{
    return strtoupper(squish($raw));
}

function room_error(string $clean): ?string
{
    if ($clean === '') {
        return 'Enter a room number.';
    }
    if (strlen($clean) > ROOM_MAX_LEN) {
        return 'Room number must be ' . ROOM_MAX_LEN . ' characters or fewer.';
    }
    if (count(explode(' ', $clean)) > ROOM_MAX_WORDS) {
        return 'Room number can have at most ' . ROOM_MAX_WORDS . ' words.';
    }
    if (!preg_match('/^[A-Z0-9]+(?:[ \-][A-Z0-9]+)*$/', $clean)) {
        return 'Room number can only contain letters, numbers, spaces and hyphens.';
    }
    return null;
}

/** Search boxes: tidy and cap the length. (Wildcards are escaped separately by like_escape().) */
function clean_search(?string $raw): string
{
    return mb_substr(squish($raw), 0, SEARCH_MAX_LEN);
}

/** Makes % and _ typed by the user match literally inside a LIKE pattern. */
function like_escape(string $s): string
{
    return addcslashes($s, '%_\\');
}

/**
 * Short name for the navbar / sidebar: first word of the first name + last word of the last name.
 * "Jose Juan" + "De Rizal" -> "Jose Rizal".
 */
function short_name(?string $first, ?string $last, string $fallback = 'User'): string
{
    $parts = preg_split('/\s+/u', trim((string) $first . ' ' . (string) $last), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$parts) {
        return $fallback;
    }
    return count($parts) === 1 ? $parts[0] : $parts[0] . ' ' . end($parts);
}