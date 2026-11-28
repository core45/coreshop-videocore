<?php

declare(strict_types=1);

/**
 * Messages of the video attachment rules (namespace videocore::attachment).
 */
return [
    'unknown_video' => 'Dieses VideoCore-Video befindet sich nicht in der Bibliothek. Führen Sie auf der Seite „Videos“ eine Synchronisierung durch und versuchen Sie es erneut.',
    'deleted' => 'Dieses VideoCore-Video wurde gelöscht und kann nicht mehr verwendet werden.',
    'failed' => 'Die Verarbeitung dieses VideoCore-Videos ist fehlgeschlagen, es kann nicht abgespielt werden. Verarbeiten Sie es in VideoCore erneut oder wählen Sie ein anderes.',
    'archived' => 'Dieses VideoCore-Video ist archiviert und kann nicht mehr abgespielt werden. Wählen Sie ein anderes.',
    'unknown_state' => 'Der Status dieses VideoCore-Videos wird nicht erkannt. Führen Sie auf der Seite „Videos“ eine Synchronisierung durch und versuchen Sie es erneut.',
    'processing' => 'Dieses Video wird noch vorbereitet. Es wird abgespielt, sobald es bereit ist.',
    'protected_public' => 'Ein geschütztes Video wird nur auf Lektionsseiten abgespielt. Öffentliche Inhalte (Produkte, Beiträge, die kostenlose Lektionsseite) benötigen ein eigenes öffentliches Video.',
    'ensure' => [
        'no_origins' => 'Für VideoCore ist keine Shop-Website konfiguriert (VIDEOCORE_ORIGINS), daher wurde das Video für keine Website zugelassen.',
        'ability_missing' => 'Der VideoCore-API-Schlüssel darf keine Videos ändern, daher wurde das Video nicht für die Shop-Websites zugelassen. Erstellen Sie einen Schlüssel mit der Berechtigung videos:write.',
        'unavailable' => 'Der Inhalt wurde gespeichert, es konnte jedoch nicht geprüft werden, ob das Video auf den Shop-Websites zugelassen ist. Speichern Sie ihn später erneut.',
    ],
    'notice_title' => 'VideoCore-Video',
    'input' => [
        'invalid_type' => 'Dieser Videowert ist ungültig. Geben Sie eine Video-URL ein oder lassen Sie das Feld leer.',
    ],
];
