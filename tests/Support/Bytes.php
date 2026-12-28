<?php

namespace NeraStatic\LaravelContent\Tests\Support;

/**
 * The first bytes of each allowed file type, for a test that needs a file
 * the asset folder holds but not a picture one can look at.
 */
final class Bytes
{
    public const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF";

    public const PNG = "\x89PNG\r\n\x1A\n\x00\x00\x00\rIHDR";

    public const GIF = 'GIF89a';

    public const WEBP = "RIFF\x24\x00\x00\x00WEBPVP8 ";

    public const AVIF = "\x00\x00\x00\x1Cftypavif\x00\x00\x00\x00avifmif1miaf";

    public const PDF = "%PDF-1.4\n";
}
