ALTER TABLE Ticket
  DROP INDEX uq_showtime_seat,
  ADD INDEX idx_ticket_showtime_seat (ShowtimeID, SeatNumber);
