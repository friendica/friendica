# Table listen

Listen activities (scrobbles) of local users and remote contacts

## Fields

| Field     | Description                                                                 | Type         | Null | Key | Default             | Extra          |
| --------- | --------------------------------------------------------------------------- | ------------ | ---- | --- | ------------------- | -------------- |
| id        | sequential ID                                                               | int unsigned | NO   | PRI | NULL                | auto_increment |
| uri-id    | Id of the item-uri table entry that contains the uri of the listen activity | int unsigned | NO   |     | NULL                |                |
| author-id | Link to the contact table with uid=0 of the listener                        | int unsigned | NO   |     | NULL                |                |
| track-id  | Link to the listen-track table                                              | int unsigned | NO   |     | NULL                |                |
| created   | Date when the track had been listened to                                    | datetime     | NO   |     | 0001-01-01 00:00:00 |                |
| received  | Date when the listen activity had been received                             | datetime     | NO   |     | 0001-01-01 00:00:00 |                |

## Indexes

| Name               | Fields              |
| ------------------ | ------------------- |
| PRIMARY            | id                  |
| uri-id             | UNIQUE, uri-id      |
| author-id_created  | author-id, created  |
| track-id_author-id | track-id, author-id |
| received           | received            |

## Foreign keys

| Field | Target Table | Target Field |
|-------|--------------|--------------|
| uri-id | [item-uri](help/spec/database/db-item-uri) | id |
| author-id | [contact](help/spec/database/db-contact) | id |
| track-id | [listen-track](help/spec/database/db-listen-track) | id |

Return to [database documentation](help/spec/database/index)
