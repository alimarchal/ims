# Request: room-kind rules in scheduling (catalog -> billing / enrolments)

Catalog now stores an optional rule "course category X may only use room kinds ..." (`category_room_rules`, service
`App\Services\Catalog\RoomRules`). Nothing enforces it yet. Please call `RoomRules::assertAllowed($course->category->value, $room->kind->value)`
in the seat-picking / `CapacityService::assertAvailable` path (a category without rules is unrestricted, so it is safe to call always) and filter the
room dropdown with `allows()`. Room kinds are now: lab, classroom, computer_lab, design_lab, english_room, workshop, seminar.
