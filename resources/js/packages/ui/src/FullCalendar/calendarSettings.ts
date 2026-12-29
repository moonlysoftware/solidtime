export type EventTimeDisplay = 'duration' | 'range';

export type CalendarView = 'timeGridWeek' | 'timeGridWorkWeek' | 'timeGridDay';

export interface CalendarSettings {
    // The view the calendar opens with
    view?: CalendarView;
    snapMinutes: number;
    startHour: number;
    endHour: number;
    slotMinutes: number;
    // What time entry boxes show below the title: the duration or "start - end"
    eventTimeDisplay: EventTimeDisplay;
    // Merges back-to-back activity of the same app into one block
    groupActivity: boolean;
}
