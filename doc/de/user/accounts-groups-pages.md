# Accounttypen: Gruppen und Seiten

In Friendica kannst Du auch Accounts erstellen, die als Diskussionsgruppe, Promi-Seite, Ankündigungskanal, Nachrichtenseite oder Seite einer Organisation dienen.
Du kannst die Verwaltung dieser Accounts an andere Accounts übertragen oder einen Account als Verwalter festlegen, um einfach zwischen mehreren Identitäten zu wechseln.

Jeder Account in Friendica hat einen einmaligen Spitznamen.
Das gilt für alle Accounts, egal ob es sich um persönliche Profile oder um Gruppen handelt.

## Accounts verwalten

Um einen neuen verknüpften Account zu erstellen, zum Beispiel für eine Gruppe, melde Dich mit Deinem normalen Account an und gehe auf Einstellungen > Accounts Verwalten.
Dort kannst Du weitere Accounts mit neuen Spitznamen registrieren, die mit Deinem Hauptaccount verknüpft sind.
Bitte beachte, dass der Administrator die Registrierung neuer Accounts sperren oder an Bedingungen knüpfen kann.

Du kannst Bevollmächtigte bestimmen, die Deinen neuen Account verwalten.
Auf der Seite "Accounts Verwalten" findest Du im Bereich "Bevollmächtigte" unter "Potentielle Bevollmächtigte" eine Liste Deiner Kontakte auf diesem Server.
Wenn Du eine oder mehrere Personen auswählst, können sie Kontakte, Profile und alle Inhalte dieses Accounts bearbeiten.
Bitte nutze diese Einstellung mit Vorsicht.
Bevollmächtigte können keine grundlegenden Einstellungen wie das Passwort oder den Accounttyp ändern und den Account nicht löschen.

Auf dieser Seite kannst Du außerdem einen Account als Verwalter festlegen.
Wenn Dein Hauptaccount der Verwalter ist, kannst Du einfach zwischen Deinen Identitäten wechseln und Deine Gruppen und anderen Accounts verwalten.

## Accounttypen

Gehe im neuen Account auf Einstellungen > Nutzerkonto.
Am Ende der Seite findest Du den Bereich "Erweiterte Konto-/Seitentyp-Einstellungen".
Normalerweise nutzt Du "Persönliche Seite" mit "Normales Konto" für einen persönlichen Account, bei dem Du Kontaktanfragen selbst bestätigst.
Das ist die Standardeinstellung.
Auf dieser Seite kannst Du den Accounttyp bei Bedarf ändern.

Die anderen Varianten der persönlichen Seite sind "Marktschreier-Konto" und "Automatische Freunde-Seite".
Ein Marktschreier-Konto ist ein Ankündigungskanal, der Anfragen von Folgenden automatisch bestätigt.
Alles, was der Account schreibt, geht an die Folgenden, aber es gibt keine Möglichkeit zu interagieren.
Diese Einstellung wird normalerweise für Ankündigungen oder die Kommunikation von Unternehmen genutzt.
Die "Automatische Freunde-Seite" bestätigt alle Kontaktanfragen automatisch als Freunde.

Neben der persönlichen Seite gibt es die Organisationsseite, die Nachrichtenseite und die Gemeinschaftsgruppe.
Organisations- und Nachrichtenseiten bestätigen Kontaktanfragen automatisch als Folgende.
Gemeinschaftsgruppen werden im nächsten Abschnitt beschrieben.

## Gruppen

Eine Gruppe ist ein Account, der Beiträge an alle seine Mitglieder weitergibt.
Am ehesten entspricht das einer Facebook-Gruppe oder einer Lemmy-Community.

Vor Version 2023.12 hießen Gruppen "Foren" und Circles hießen "Gruppen".
Ältere Texte können noch diese Namen verwenden.
Heute ist eine Gruppe ein gemeinsamer Ort, um über ein Thema zu diskutieren, und ein [Circle](help/user/circles-and-privacy) sortiert Deine eigenen Kontakte.

### Gruppentypen

Der Besitzer wählt den Typ in den Einstellungen des Gruppen-Accounts aus, siehe oben unter "Accounttypen".

| Gruppentyp | Wer kann beitreten | Wer kann die Beiträge lesen |
|---|---|---|
| Öffentliche Gruppe | Alle, Anfragen werden automatisch bestätigt | Alle |
| Öffentliche Gruppe - Beschränkt | Alle, deren Anfrage der Besitzer der Gruppe bestätigt | Alle |
| Private Gruppe | Alle, deren Anfrage der Besitzer der Gruppe bestätigt | Nur die Gruppenmitglieder |

Private Gruppen sind noch als experimentell gekennzeichnet.
Mitglieder können Beiträge und Kommentare verpassen, vor allem wenn ihr Account auf einem anderen Server liegt als die Gruppe.

### Einer Gruppe beitreten

Folge der Gruppe wie jedem anderen Account.
Du bist Mitglied, sobald Deine Anfrage bestätigt ist.
Die Gruppe muss Dir nicht zurückfolgen.
Um die Gruppe zu verlassen, entfolge ihr.

### In einer Gruppe schreiben

Tritt der Gruppe zuerst bei und erwähne sie dann in einem neuen Beitrag.
Du kannst die Gruppe "fahrrad" auf zwei Arten erwähnen:

* `!fahrrad` schickt den Beitrag nur an die Gruppe. Das ist der empfohlene Weg.
* `@fahrrad` schickt den Beitrag an die Gruppe und an Deine Folgenden.

Wenn die Gruppe auf einem anderen Server liegt, ergänze den Servernamen, zum Beispiel `!fahrrad@forum.example`.
Der Button "Beitrag an Gruppe" auf dem Profil der Gruppe fügt die Erwähnung mit `!` für Dich ein.

Die Tabelle zeigt, wer Deinen Beitrag erhält:

| Gruppentyp | Erwähnung | Berechtigungen Deines Beitrags | Gruppenmitglieder | Deine Folgenden | Alle anderen |
|---|---|---|---|---|---|
| Öffentlich, auch beschränkt | `!` | Beliebig | Ja | Nein | Können ihn lesen |
| Öffentlich, auch beschränkt | `@` | Öffentlich | Ja | Ja | Können ihn lesen |
| Öffentlich, auch beschränkt | `@` | Begrenzt | Nein | Nur die ausgewählten | Nein |
| Privat | `!` oder `@` | Beliebig | Ja | Nein | Nein |

Für einen Beitrag an eine private Gruppe musst Du die Berechtigungen nicht ändern.
Friendica beschränkt den Beitrag für Dich auf die Gruppenmitglieder.
Es reicht nicht, die Gruppe in den Berechtigungen auszuwählen, die Erwähnung ist immer nötig.

Ein Beitrag mit `!` an eine öffentliche Gruppe ist nicht geheim.
Deine Folgenden erhalten ihn nicht, aber er ist auf Deinem Profil und auf der Seite der Gruppe sichtbar.

Nutze `!` nur für eine Gruppe pro Beitrag, denn ein Beitrag kann nur zu einer Gruppe gehören.

### Kommentare

Die Gruppe gibt auch Kommentare zu ihren Beiträgen weiter, Du musst die Gruppe nicht noch einmal erwähnen.
Wenn Du eine Gruppe in einem Kommentar erwähnst, wird die Unterhaltung nicht an diese Gruppe geschickt.

### Eine private Gruppe als Gruppenchat nutzen

Eine private Gruppe ähnelt einem Gruppenchat, weil nur die Mitglieder die Beiträge und Kommentare sehen können.
Es gibt aber keinen Live-Chat, und die Beiträge sind nicht Ende-zu-Ende-verschlüsselt.
Um nur wenige Personen zu erreichen, kannst Du sie stattdessen mit `@!` erwähnen, siehe [Tags und Erwähnungen](help/user/tags-and-mentions).
Für echte Live-Chats siehe [Chats](help/user/chats).

### Gruppen und andere Netzwerke

Gruppen nutzen das ActivityPub-Protokoll, daher braucht man keinen Friendica-Account, um mitzumachen.

* **Mastodon**: Folge der Gruppe und erwähne sie mit `@fahrrad@forum.example` in einem öffentlichen Beitrag. Mastodon kennt die Erwähnung mit `!` nicht. Die Beiträge der Gruppe erscheinen als geteilte Beiträge.
* **Lemmy**: Friendica-Gruppen und Lemmy-Communitys funktionieren gleich. Du kannst einer Lemmy-Community von Friendica aus folgen und mit `!` in ihr schreiben.
* **Diaspora**: Gruppen werden nicht unterstützt.
