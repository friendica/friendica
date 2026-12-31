# Table tag-relation

Relations between federated categories

## Fields

| Field      | Description                                                        | Type             | Null | Key | Default | Extra |
| ---------- | ------------------------------------------------------------------ | ---------------- | ---- | --- | ------- | ----- |
| tid        | Tag id of the category                                             | int unsigned     | NO   | PRI | NULL    |       |
| type       | Type of the relation (inScheme, exactMatch, closeMatch or broader) | tinyint unsigned | NO   | PRI | NULL    |       |
| target-tid | Tag id of the related category or scheme                           | int unsigned     | NO   | PRI | NULL    |       |

## Indexes

| Name       | Fields                |
| ---------- | --------------------- |
| PRIMARY    | tid, type, target-tid |
| target-tid | target-tid            |

## Foreign keys

| Field | Target Table | Target Field |
|-------|--------------|--------------|
| tid | [tag](help/spec/database/db-tag) | id |
| target-tid | [tag](help/spec/database/db-tag) | id |

Return to [database documentation](help/spec/database/index)
