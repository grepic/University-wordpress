<?php
/**
 * Plugin Name:       Uni Media
 * Description:       Fills in alt text, title and caption when an image or video is uploaded (from the photo's own data, the page it was added to and the file name, or optionally an AI service), and lists what editors still need to check: alt text filled in automatically, images without alt text and videos without captions.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-media
 * Uni Group:         Platform
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/AltText.php';

use Grepic\Uni\Media\AltText;

AltText::boot();
