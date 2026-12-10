CREATE DATABASE IF NOT EXISTS cinema_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cinema_booking;

-- This is a fresh-install/reset script: the following drops permanently remove existing table data.
DROP TABLE IF EXISTS FoodOrderDetail;
DROP TABLE IF EXISTS Ticket;
DROP TABLE IF EXISTS SeatHold;
DROP TABLE IF EXISTS OrderPromo;
DROP TABLE IF EXISTS `Order`;
DROP TABLE IF EXISTS Promotion;
DROP TABLE IF EXISTS Redemption;
DROP TABLE IF EXISTS Reward;
DROP TABLE IF EXISTS Showtime;
DROP TABLE IF EXISTS Food;
DROP TABLE IF EXISTS Movie;
DROP TABLE IF EXISTS Hall;
DROP TABLE IF EXISTS Cinema;
DROP TABLE IF EXISTS User;
DROP TABLE IF EXISTS UserTier;

CREATE TABLE UserTier (
  TierID INT(11) NOT NULL AUTO_INCREMENT,
  TierName VARCHAR(20) NOT NULL,
  GetPointRate DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  RequiredPoints INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (TierID)
) ENGINE=InnoDB;

CREATE TABLE User (
  UserID INT(11) NOT NULL AUTO_INCREMENT,
  UserName VARCHAR(30) NOT NULL,
  UserEmail VARCHAR(50) NOT NULL,
  UserPassword VARCHAR(255) NOT NULL,
  UserPhone VARCHAR(20) DEFAULT NULL,
  UserGender VARCHAR(10) DEFAULT NULL,
  PointsBalance INT(11) NOT NULL DEFAULT 0,
  TotalPoints INT(11) NOT NULL DEFAULT 0,
  TierID INT(11) NOT NULL DEFAULT 1,
  UserRole INT(11) NOT NULL DEFAULT 1,
  MembershipStatus VARCHAR(20) NOT NULL DEFAULT 'Active',
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (UserID),
  UNIQUE KEY uq_user_email (UserEmail),
  CONSTRAINT fk_user_tier FOREIGN KEY (TierID) REFERENCES UserTier(TierID)
) ENGINE=InnoDB;

CREATE TABLE Reward (
  RewardID INT(11) NOT NULL AUTO_INCREMENT,
  RewardName VARCHAR(50) NOT NULL,
  RewardType VARCHAR(20) NOT NULL,
  PointsRequired INT(11) NOT NULL,
  Stock INT(11) NOT NULL DEFAULT 0,
  VoucherAmount DECIMAL(10,2) DEFAULT NULL,
  VoucherScope VARCHAR(20) NOT NULL DEFAULT 'all',
  PRIMARY KEY (RewardID)
) ENGINE=InnoDB;

CREATE TABLE Redemption (
  RedemptionID INT(11) NOT NULL AUTO_INCREMENT,
  UserID INT(11) NOT NULL,
  RewardID INT(11) NOT NULL,
  PointsDeducted INT(11) NOT NULL,
  RedeemDate DATE NOT NULL,
  Status VARCHAR(20) NOT NULL DEFAULT 'Available',
  PRIMARY KEY (RedemptionID),
  CONSTRAINT fk_redemption_user FOREIGN KEY (UserID) REFERENCES User(UserID),
  CONSTRAINT fk_redemption_reward FOREIGN KEY (RewardID) REFERENCES Reward(RewardID)
) ENGINE=InnoDB;

CREATE TABLE Cinema (
  CinemaID INT(11) NOT NULL AUTO_INCREMENT,
  CinemaName VARCHAR(100) NOT NULL,
  Location VARCHAR(100) NOT NULL,
  PRIMARY KEY (CinemaID)
) ENGINE=InnoDB;

CREATE TABLE Hall (
  HallID INT(11) NOT NULL AUTO_INCREMENT,
  HallType VARCHAR(20) NOT NULL,
  Capacity INT(11) NOT NULL,
  CinemaID INT(11) NOT NULL,
  RowsCount INT(11) NOT NULL DEFAULT 8,
  SeatsPerRow INT(11) NOT NULL DEFAULT 10,
  PRIMARY KEY (HallID),
  CONSTRAINT fk_hall_cinema FOREIGN KEY (CinemaID) REFERENCES Cinema(CinemaID)
) ENGINE=InnoDB;

CREATE TABLE Movie (
  MovieID INT(11) NOT NULL AUTO_INCREMENT,
  MovieName VARCHAR(100) NOT NULL,
  MovieType VARCHAR(20) NOT NULL,
  MovieDuration INT(11) NOT NULL,
  MovieLanguage VARCHAR(30) NOT NULL DEFAULT 'English',
  Rating VARCHAR(10) NOT NULL DEFAULT 'PG13',
  ReleaseDate DATE DEFAULT NULL,
  Description TEXT NOT NULL,
  PosterUrl VARCHAR(255) DEFAULT NULL,
  Status VARCHAR(20) NOT NULL DEFAULT 'Now Showing',
  PRIMARY KEY (MovieID)
) ENGINE=InnoDB;

CREATE TABLE Showtime (
  ShowtimeID INT(11) NOT NULL AUTO_INCREMENT,
  MovieID INT(11) NOT NULL,
  HallID INT(11) NOT NULL,
  ShowDate DATE NOT NULL,
  StartTime TIME NOT NULL,
  BasePrice DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (ShowtimeID),
  CONSTRAINT fk_showtime_movie FOREIGN KEY (MovieID) REFERENCES Movie(MovieID) ON DELETE CASCADE,
  CONSTRAINT fk_showtime_hall FOREIGN KEY (HallID) REFERENCES Hall(HallID)
) ENGINE=InnoDB;

CREATE TABLE Food (
  FoodID INT(11) NOT NULL AUTO_INCREMENT,
  FoodCode VARCHAR(10) DEFAULT NULL,
  FoodName VARCHAR(80) NOT NULL,
  FoodType VARCHAR(20) NOT NULL,
  FoodQty INT(11) NOT NULL DEFAULT 0,
  FoodPrice DECIMAL(10,2) NOT NULL,
  PointsRequired INT(11) NOT NULL DEFAULT 0,
  ExpiryDate DATE DEFAULT NULL,
  PRIMARY KEY (FoodID)
) ENGINE=InnoDB;

CREATE TABLE Promotion (
  PromoID INT(11) NOT NULL AUTO_INCREMENT,
  PromoCode VARCHAR(30) NOT NULL,
  PromoName VARCHAR(80) NOT NULL,
  DiscountType VARCHAR(20) NOT NULL DEFAULT 'percent',
  DiscountValue DECIMAL(10,2) NOT NULL,
  ValidFrom DATE NOT NULL,
  ValidTo DATE NOT NULL,
  Status VARCHAR(20) NOT NULL DEFAULT 'Active',
  PRIMARY KEY (PromoID),
  UNIQUE KEY uq_promo_code (PromoCode)
) ENGINE=InnoDB;

CREATE TABLE `Order` (
  OrderID INT(11) NOT NULL AUTO_INCREMENT,
  UserID INT(11) NOT NULL,
  PointsUsed INT(11) NOT NULL DEFAULT 0,
  PointsEarned INT(11) NOT NULL DEFAULT 0,
  OrderDateTime DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PaymentMethod VARCHAR(20) DEFAULT NULL,
  PaymentStatus VARCHAR(20) NOT NULL DEFAULT 'Pending',
  PromoID INT(11) DEFAULT NULL,
  DiscountAmount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  TotalAmount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (OrderID),
  CONSTRAINT fk_order_user FOREIGN KEY (UserID) REFERENCES User(UserID),
  CONSTRAINT fk_order_promo FOREIGN KEY (PromoID) REFERENCES Promotion(PromoID)
) ENGINE=InnoDB;

CREATE TABLE Ticket (
  TicketID INT(11) NOT NULL AUTO_INCREMENT,
  SeatNumber VARCHAR(5) NOT NULL,
  TicketType VARCHAR(10) NOT NULL,
  OrderID INT(11) NOT NULL,
  ShowtimeID INT(11) NOT NULL,
  TicketPrice DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (TicketID),
  -- Keep historical cancelled tickets while allowing the same seat to be booked again.
  KEY idx_ticket_showtime_seat (ShowtimeID, SeatNumber),
  CONSTRAINT fk_ticket_order FOREIGN KEY (OrderID) REFERENCES `Order`(OrderID) ON DELETE CASCADE,
  CONSTRAINT fk_ticket_showtime FOREIGN KEY (ShowtimeID) REFERENCES Showtime(ShowtimeID)
) ENGINE=InnoDB;

CREATE TABLE SeatHold (
  HoldID INT(11) NOT NULL AUTO_INCREMENT,
  ShowtimeID INT(11) NOT NULL,
  SeatNumber VARCHAR(5) NOT NULL,
  UserID INT(11) NOT NULL,
  ExpiresAt DATETIME NOT NULL,
  PRIMARY KEY (HoldID),
  UNIQUE KEY uq_hold_seat (ShowtimeID, SeatNumber),
  CONSTRAINT fk_hold_showtime FOREIGN KEY (ShowtimeID) REFERENCES Showtime(ShowtimeID) ON DELETE CASCADE,
  CONSTRAINT fk_hold_user FOREIGN KEY (UserID) REFERENCES User(UserID) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE FoodOrderDetail (
  FoodOrderID INT(11) NOT NULL AUTO_INCREMENT,
  OrderID INT(11) NOT NULL,
  FoodID INT(11) NOT NULL,
  FoodStock INT(11) NOT NULL,
  PointsPaid INT(11) NOT NULL DEFAULT 0,
  SubTotal DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (FoodOrderID),
  CONSTRAINT fk_fod_order FOREIGN KEY (OrderID) REFERENCES `Order`(OrderID) ON DELETE CASCADE,
  CONSTRAINT fk_fod_food FOREIGN KEY (FoodID) REFERENCES Food(FoodID)
) ENGINE=InnoDB;

INSERT INTO UserTier (TierName, GetPointRate, RequiredPoints) VALUES
('Silver', 1.00, 0),
('Gold', 1.25, 500),
('Platinum', 1.50, 1500);

-- Hall.CinemaID values below depend on these cinema rows being inserted in this order.
INSERT INTO Cinema (CinemaName, Location) VALUES
('Starlight Cinema', 'Klcc'),
('Starlight Cinema', 'Lalaport'),
('Starlight Cinema', '1 Utama'),
('Starlight Cinema', 'Pavilion Bukit Bintang'),
('Starlight Cinema', 'Mid Valley'),
('Starlight Cinema', 'Sunway Putra'),
('Starlight Cinema', 'Sunway Velocity'),
('Starlight Cinema', 'Sunway Pyramid');

-- Showtime seed HallID values below refer to halls in this insertion order.
INSERT INTO Hall (HallType, Capacity, CinemaID, RowsCount, SeatsPerRow) VALUES
('Deluxe', 80, 1, 8, 10),
('Indulge', 80, 1, 8, 10),
('Imax', 80, 1, 8, 10),
('Big Screen', 80, 1, 8, 10),
('Dolby Cinema', 80, 1, 8, 10),
('Deluxe', 80, 2, 8, 10),
('Indulge', 80, 2, 8, 10),
('Imax', 80, 2, 8, 10),
('Big Screen', 80, 2, 8, 10),
('4DX', 80, 2, 8, 10),
('Deluxe', 80, 3, 8, 10),
('Indulge', 80, 3, 8, 10),
('Imax', 80, 3, 8, 10),
('Big Screen', 80, 3, 8, 10),
('4DX', 80, 3, 8, 10),
('ScreenX', 80, 3, 8, 10),
('Dolby Cinema', 80, 3, 8, 10),
('Deluxe', 80, 4, 8, 10),
('Imax', 80, 4, 8, 10),
('Big Screen', 80, 4, 8, 10),
('4DX', 80, 4, 8, 10),
('Dolby Cinema', 80, 4, 8, 10),
('Deluxe', 80, 5, 8, 10),
('Indulge', 80, 5, 8, 10),
('Big Screen', 80, 5, 8, 10),
('ScreenX', 80, 5, 8, 10),
('Dolby Cinema', 80, 5, 8, 10),
('Deluxe', 80, 6, 8, 10),
('Indulge', 80, 6, 8, 10),
('Imax', 80, 6, 8, 10),
('Big Screen', 80, 6, 8, 10),
('Deluxe', 80, 7, 8, 10),
('Indulge', 80, 7, 8, 10),
('Imax', 80, 7, 8, 10),
('Big Screen', 80, 7, 8, 10),
('ScreenX', 80, 7, 8, 10),
('Dolby Cinema', 80, 7, 8, 10),
('Deluxe', 80, 8, 8, 10),
('Indulge', 80, 8, 8, 10),
('Imax', 80, 8, 8, 10),
('Big Screen', 80, 8, 8, 10),
('4DX', 80, 8, 8, 10),
('ScreenX', 80, 8, 8, 10),
('Dolby Cinema', 80, 8, 8, 10);

INSERT INTO Movie (MovieName, MovieType, MovieDuration, MovieLanguage, Rating, ReleaseDate, Description, PosterUrl, Status) VALUES
('Neon Horizon', 'Action', 128, 'English', 'PG13', '2025-11-01', 'A courier races across a collapsing mega-city to deliver a drive that can reboot the grid.', '/cinema_Booking/booking.php/assets/images/posters/neon-horizon.svg', 'Now Showing'),
('Whisper House', 'Horror', 102, 'English', '18', '2025-10-18', 'A family inherits a coastal manor that records every secret whispered inside its walls.', '/cinema_Booking/booking.php/assets/images/posters/whisper-house.svg', 'Now Showing'),
('Sky Garden', 'Romance', 115, 'Mandarin', 'PG13', '2025-12-01', 'Two botanists fall in love while restoring a rooftop garden above a noisy city.', '/cinema_Booking/booking.php/assets/images/posters/sky-garden.svg', 'Now Showing'),
('Laugh Track', 'Comedy', 98, 'English', 'PG13', '2025-09-12', 'A washed-up sitcom writer must save live television in one chaotic night.', '/cinema_Booking/booking.php/assets/images/posters/laugh-track.svg', 'Now Showing'),
('Crown of Ash', 'Fantasy', 141, 'English', 'PG13', '2025-08-20', 'A reluctant heir must reclaim a kingdom buried under volcanic glass.', '/cinema_Booking/booking.php/assets/images/posters/crown-of-ash.svg', 'Now Showing'),
('Last Train Home', 'Drama', 119, 'Malay', 'PG13', '2025-07-05', 'A conductor spends one night helping passengers finish unfinished goodbyes.', '/cinema_Booking/booking.php/assets/images/posters/last-train-home.svg', 'Now Showing'),
('Pixel Heist', 'Action', 110, 'English', 'PG13', '2026-01-10', 'Gamers are pulled into a virtual vault where stolen memories are currency.', '/cinema_Booking/booking.php/assets/images/posters/pixel-heist.svg', 'Coming Soon'),
('Moonlight Recipe', 'Romance', 108, 'Japanese', 'PG', '2026-02-14', 'A pastry chef and a night-shift astronomer share a tiny kitchen under the stars.', '/cinema_Booking/booking.php/assets/images/posters/moonlight-recipe.svg', 'Coming Soon');

-- Seed screenings use relative dates so they stay near the install date.
INSERT INTO Showtime (MovieID, HallID, ShowDate, StartTime, BasePrice) VALUES
(1, 6, CURDATE(), '14:00:00', 22.00),
(1, 1, CURDATE(), '19:30:00', 28.00),
(1, 11, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '20:00:00', 28.00),
(1, 15, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '22:00:00', 28.00),
(1, 20, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '17:45:00', 28.00),
(2, 5, CURDATE(), '16:15:00', 18.00),
(2, 30, CURDATE(), '21:00:00', 20.00),
(2, 26, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', 28.00),
(2, 39, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:30:00', 28.00),
(2, 40, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '12:00:00', 28.00),
(3, 30, CURDATE(), '13:00:00', 18.00),
(3, 43, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:45:00', 28.00),
(3, 22, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:30:00', 28.00),
(3, 29, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '14:00:00', 28.00),
(3, 42, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '16:00:00', 28.00),
(4, 19, CURDATE(), '11:30:00', 16.00),
(4, 42, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:00:00', 28.00),
(4, 24, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '11:45:00', 28.00),
(4, 34, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', 28.00),
(4, 12, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:30:00', 28.00),
(5, 2, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '15:00:00', 24.00),
(5, 12, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '18:30:00', 24.00),
(5, 25, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '14:30:00', 24.00),
(5, 32, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '15:00:00', 24.00),
(5, 9, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '20:00:00', 24.00),
(6, 7, CURDATE(), '17:20:00', 18.00),
(6, 9, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '21:45:00', 24.00),
(6, 14, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '13:30:00', 24.00),
(6, 18, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '16:30:00', 24.00),
(6, 23, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '17:00:00', 24.00),
(7, 3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '19:30:00', 28.00),
(7, 8, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:30:00', 28.00),
(7, 13, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:30:00', 28.00),
(7, 17, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '11:00:00', 28.00),
(7, 21, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:00:00', 28.00),
(8, 4, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '20:45:00', 28.00),
(8, 10, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '22:45:00', 28.00),
(8, 16, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', 28.00),
(8, 27, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:45:00', 28.00),
(8, 31, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '18:45:00', 28.00);

INSERT INTO Food (FoodCode, FoodName, FoodType, FoodQty, FoodPrice, PointsRequired, ExpiryDate) VALUES
('F101', 'Popcorn', 'Snacks', 120, 12.00, 0, '2025-05-20'),
('F102', 'Nachos', 'Snacks', 80, 14.00, 0, '2025-05-18'),
('F103', 'Cheese Pizza', 'Main Course', 45, 18.00, 0, '2025-05-21'),
('F104', 'Chicken Burger', 'Main Course', 30, 16.00, 0, '2025-05-19'),
('F105', 'Coca Cola', 'Beverages', 200, 6.00, 0, '2025-05-25'),
('F106', 'Bottled Water', 'Beverages', 150, 4.00, 0, '2025-05-30');

INSERT INTO Reward (RewardName, RewardType, PointsRequired, Stock, VoucherAmount, VoucherScope) VALUES
('RM10 Food Voucher', 'voucher', 200, 40, 12.00, 'food'),
('Movie Poster Card', 'Collectibles', 150, 25, NULL, 'all'),
('RM10 Ticket Voucher', 'voucher', 400, 20, 10.00, 'tickets');

INSERT INTO Promotion (PromoCode, PromoName, DiscountType, DiscountValue, ValidFrom, ValidTo, Status) VALUES
('CINEMA10', 'Weekend 10% Off', 'percent', 10.00, '2025-01-01', '2027-12-31', 'Active'),
('FNB5', 'Concession RM5 Off', 'fixed', 5.00, '2025-01-01', '2027-12-31', 'Active');
