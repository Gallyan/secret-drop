<?php

namespace App\Mail;

/**
 * Amber super-admin identity shared by every operator email rendered with the emails.layouts.operator layout.
 *
 * The level pill takes the identity gradient by default; a mailable may override pillStart and pillEnd.
 */
trait HasOperatorIdentity
{
    private const string IDENTITY_GRADIENT_START = '#d97706';

    private const string IDENTITY_GRADIENT_END = '#ea580c';

    private const string IDENTITY_HEADER_BG_START = 'rgba(217, 119, 6, 0.06)';

    private const string IDENTITY_HEADER_BG_END = 'rgba(234, 88, 12, 0.02)';

    private const string IDENTITY_HEADER_BG_DARK_START = 'rgba(217, 119, 6, 0.12)';

    private const string IDENTITY_HEADER_BG_DARK_END = 'rgba(234, 88, 12, 0.04)';

    /**
     * @return array{
     *     gradientStart: string,
     *     gradientEnd: string,
     *     headerBgStart: string,
     *     headerBgEnd: string,
     *     headerBgDarkStart: string,
     *     headerBgDarkEnd: string,
     *     pillStart: string,
     *     pillEnd: string
     * }
     */
    private function operatorIdentity(): array
    {
        return [
            'gradientStart' => self::IDENTITY_GRADIENT_START,
            'gradientEnd' => self::IDENTITY_GRADIENT_END,
            'headerBgStart' => self::IDENTITY_HEADER_BG_START,
            'headerBgEnd' => self::IDENTITY_HEADER_BG_END,
            'headerBgDarkStart' => self::IDENTITY_HEADER_BG_DARK_START,
            'headerBgDarkEnd' => self::IDENTITY_HEADER_BG_DARK_END,
            'pillStart' => self::IDENTITY_GRADIENT_START,
            'pillEnd' => self::IDENTITY_GRADIENT_END,
        ];
    }
}
