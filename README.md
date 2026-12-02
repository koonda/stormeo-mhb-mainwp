# STORMEO – Must-Have Backup pro MainWP

Most mezi **Must-Have Backup** a **MainWP Pro Reports**. MainWP zná zálohy jen z UpdraftPlus a pár dalších pluginů. Tenhle plugin po každé plné záloze z Must-Have Backup zapíše záznam do **MainWP Child Reports**, takže se zálohy počítají v reportech (tokeny `[backup.created.count]`, `[backup.created.date]`, `[backup.created.destination]`, `[backup.created.type]`).

## Jak to funguje

- Must-Have Backup po vytvoření plné zálohy vyšle akci `mhbackup/snapshot_created( $snapshot_id, $manifest )`.
- Plugin ji přeloží na obecnou akci `mainwp_backup( $destination, $message, $size, $status, $type )`, kterou poslouchá konektor `mainwp_backups` v MainWP Child Reports (loguje i z WP-Cronu).
- Konektor v Child Reports záznam bez `backup_time` tiše zahodí a akce `mainwp_backup` ho nepředává. Plugin ho proto na dobu svého zápisu doplní filtrem `wp_mainwp_stream_log_data` a podle `wp_mainwp_stream_record_inserted` ověří, že se záznam opravdu uložil.
- Zapisují se jen **úspěšné plné zálohy**, každá jen jednou. Pro Reports počítá každý záznam bez ohledu na stav, proto se selhání nezapisují.
- Cíl v reportu = názvy zapnutých úložišť z nastavení Must-Have Backup (např. „Google Drive“).

## Požadavky

Na každém webu: Must-Have Backup, MainWP Child a MainWP Child Reports. Bez Child Reports plugin nic nedělá. Na Dashboard instalovat nemá smysl, data vznikají na jednotlivých webech.

## Instalace

MainWP → Plugins → Install → Upload, ZIP z posledního [release](https://github.com/koonda/stormeo-mhb-mainwp/releases/latest) (`stormeo-mhb-mainwp.zip`), hromadně na weby s Must-Have Backup.

## Aktualizace

Plugin-update-checker kontroluje GitHub releases každé 2 h a plugin si sám zapíná WP auto-update. Nový release se na všechny weby nainstaluje sám, typicky do pár hodin. Do té doby je vidět jako běžná aktualizace ve wp-adminu i v MainWP.

### Vydání nové verze

```sh
bin/release.sh 1.0.1 "Krátký popis změny"
```

Skript zkontroluje čistý strom a verzi v hlavičce a v CHANGELOG.md, otaguje `v1.0.1`, pushne a vytvoří GitHub release s přílohou `stormeo-mhb-mainwp.zip` (sestavenou přes `git archive`, takže obsahuje jen soubory z repa).

## Omezení

- Akce se vyšle po vytvoření zálohy, ne po nahrání na vzdálené úložiště (Must-Have Backup na to hook nemá). Selhání nahrání hlásí Must-Have Backup e-mailem.
- Průběžné (inkrementální) zálohy se do reportu nezapisují.
- Report počítá zálohy až od instalace pluginu.
- Velikost zálohy manifest neobsahuje, v reportu zůstane prázdná.

## Filtry

- `stormeo_mhb_mainwp_destination( string $label, array $labels )` – popisek cíle v reportu.
- `stormeo_mhb_mainwp_record( array $record, string $snapshot_id, array $manifest )` – úprava záznamu, `false` = nezapisovat.
