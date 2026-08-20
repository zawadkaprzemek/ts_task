# ts-task

## Problem 1

Objaw:
- dokument mógł zostać poprawnie zatwierdzony w bazie, ale klient i tak dostawał błąd.

Przyczyna:
- `ApproveSalesDocumentHandler` najpierw zapisywał zmiany, a potem wysyłał notyfikacje,
- jeśli notyfikacja rzucała wyjątek, błąd wracał do klienta,
- przez to wyglądało, jakby operacja się nie udała, mimo że dane były już zapisane.

Zmiana:
- notyfikacje nie psują już wyniku zatwierdzenia,
- błąd z notyfikacji jest łapany i logowany,
- o sukcesie decyduje zapis dokumentu, a nie powodzenie powiadomienia.

## Problem 2

Objaw:
- `SalesDocumentController::approve()` zwracał `500` prawie dla każdego błędu,
- odpowiedź zawierała surowy komunikat wyjątku,
- kontroler robił własne zapytanie SQL zamiast użyć repozytorium.

Przyczyna:
- kontroler łapał każdy wyjątek i wszystko zamieniał na `500`,
- nie rozróżniał, czy dokument nie istnieje, ma zły stan, czy naprawdę wystąpił błąd serwera.

Zmiana:
- dodałem wyjątki `SalesDocumentNotFound` i `SalesDocumentStateConflict`,
- handlery zwracają teraz bardziej konkretne błędy,
- kontroler zwraca `404`, gdy dokument nie istnieje, `409`, gdy operacji nie da się wykonać w danym stanie, i zwykłe `500` dla innych problemów,
- po zatwierdzeniu kontroler pobiera dokument przez `SalesDocumentRepository`, bez ręcznego SQL-a,
- test kontrolera został zmieniony tak, żeby oczekiwał `404` dla brakującego dokumentu.

## Problem 3

Objaw ze zgłoszenia supportu:
- część nowych dokumentów miała zamienione dane kontrahenta i osoby tworzącej,
- problem nie występował zawsze,
- stare testy tego nie pokazywały.

Jak to diagnozowałem:
- porównałem tworzenie dokumentu przez HTTP z testami, które tworzyły dokument bezpośrednio przez `CreateSalesDocument`,
- sprawdziłem miejsca, gdzie mapowane są pola `contractor_id` i `created_by`,
- szybko wyszło, że problem jest w kontrolerze, bo tylko tam te pola były dodatkowo mapowane.

Przyczyna:
- `SalesDocumentController::resolveDocumentOwnership()` zamieniał `contractor_id` i `created_by` miejscami,
- dlatego problem dotyczył tylko dokumentów tworzonych przez HTTP,
- testy oparte bezpośrednio o `CreateSalesDocument` omijały ten błąd.

Zmiana:
- poprawiłem mapowanie pól w kontrolerze,
- dodałem test, który tworzy dokument przez HTTP i sprawdza w repozytorium, czy `contractorId` i `createdBy` są zapisane poprawnie.

## Problem 4

Zakres:
- dodałem nową operację `RejectSalesDocument` w tym samym stylu co reszta komend.

Zmiana:
- dodałem komendę `RejectSalesDocument`,
- dodałem `RejectSalesDocumentHandler`,
- rozszerzyłem `SalesDocumentStatus` o stan `Rejected`,
- odrzucenie działa tylko dla dokumentu w stanie `Draft`,
- próba odrzucenia dokumentu w innym stanie kończy się błędem domenowym.

## Decyzje techniczne

Nie aktualizowałem zależności z `composer.json`.

Powód:
- wszystko dało się naprawić na obecnych wersjach,
- problemy były w logice aplikacji, a nie w samym frameworku,
- aktualizacja Symfony tylko niepotrzebnie zwiększyłaby zakres zmian.
