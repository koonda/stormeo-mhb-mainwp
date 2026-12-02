# Changelog

## 1.0.1 – 2026-12-02

- Oprava: MainWP Child Reports (2.3.1) zálohy bez času (`backup_time`) tiše zahazoval, takže se v 1.0.0 do reportu nic nezapsalo. Čas zálohy se teď doplní přes filtr konektoru (`wp_mainwp_stream_log_data`), jen pro vlastní záznam.
- Čas zálohy z manifestu (`created_at`), když je věrohodný, jinak čas vytvoření záznamu.
- Snímek se označí jako zapsaný, až když ho Child Reports opravdu uloží (`wp_mainwp_stream_record_inserted`). Jinak se při `WP_DEBUG_LOG` zapíše chyba do logu.

## 1.0.0 – 2026-12-02

- První verze: plné zálohy z Must-Have Backup se zapisují do MainWP Child Reports (akce `mainwp_backup`) a počítají se v MainWP Pro Reports.
- Jen úspěšné plné zálohy, deduplikace podle ID snímku, cíl podle zapnutých úložišť.
- Aktualizace z GitHub releases (plugin-update-checker, kontrola každé 2 h) + automatická instalace.
