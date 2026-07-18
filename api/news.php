<?php
require __DIR__ . '/../config.php';

safe_endpoint(function (): array {
    $sql = "
        SELECT
            url_hash,
            article_url,
            title,
            published_date,
            department,
            article_text,
            list_date,
            source,
            first_seen,
            last_seen
        FROM aa_county_news
        ORDER BY
            COALESCE(published_date, STR_TO_DATE(list_date, '%m/%d/%Y')) DESC,
            last_seen DESC,
            title ASC
        LIMIT 20
    ";

    return db()->query($sql)->fetchAll();
});
