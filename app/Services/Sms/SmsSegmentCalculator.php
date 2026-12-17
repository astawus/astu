<?php

namespace App\Services\Sms;

class SmsSegmentCalculator
{
    /**
     * GSM 03.38 basic character set (single septet each).
     */
    private const GSM_BASIC = '@£$¥èéùìòÇ'."\n".'Øø'."\r".'ÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';

    /**
     * GSM 03.38 extension characters (two septets each).
     */
    private const GSM_EXTENDED = '^{}\\[~]|€';

    /**
     * Count characters, encoding, segments and remaining space for an SMS body.
     *
     * GSM-7 messages fit 160 characters in one segment or 153 per concatenated
     * segment. Characters outside GSM-7 switch the whole message to UCS-2
     * (70 characters single, 67 per concatenated segment).
     *
     * @return array{characters: int, encoding: string, units: int, segments: int, segment_size: int, remaining: int}
     */
    public function analyze(string $message): array
    {
        $characters = preg_split('//u', $message, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $characterCount = count($characters);
        $basicMap = array_fill_keys(preg_split('//u', self::GSM_BASIC, -1, PREG_SPLIT_NO_EMPTY) ?: [], true);
        $extendedMap = array_fill_keys(preg_split('//u', self::GSM_EXTENDED, -1, PREG_SPLIT_NO_EMPTY) ?: [], true);

        $encoding = 'GSM-7';
        $units = 0;

        foreach ($characters as $character) {
            if (isset($basicMap[$character])) {
                $units += 1;
            } elseif (isset($extendedMap[$character])) {
                $units += 2;
            } else {
                $encoding = 'UCS-2';
                break;
            }
        }

        if ($encoding === 'UCS-2') {
            $units = $characterCount;
            $singleLimit = 70;
            $multiLimit = 67;
        } else {
            $singleLimit = 160;
            $multiLimit = 153;
        }

        if ($units === 0) {
            return [
                'characters' => 0,
                'encoding' => $encoding,
                'units' => 0,
                'segments' => 0,
                'segment_size' => $singleLimit,
                'remaining' => $singleLimit,
            ];
        }

        if ($units <= $singleLimit) {
            $segments = 1;
            $segmentSize = $singleLimit;
        } else {
            $segments = (int) ceil($units / $multiLimit);
            $segmentSize = $multiLimit;
        }

        return [
            'characters' => $characterCount,
            'encoding' => $encoding,
            'units' => $units,
            'segments' => $segments,
            'segment_size' => $segmentSize,
            'remaining' => ($segments * $segmentSize) - $units,
        ];
    }
}
