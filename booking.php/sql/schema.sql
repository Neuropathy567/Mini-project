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
  TrailerUrl VARCHAR(500) DEFAULT NULL,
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

INSERT INTO Movie (MovieName, MovieType, MovieDuration, MovieLanguage, Rating, ReleaseDate, Description, PosterUrl, TrailerUrl, Status) VALUES
('Godzilla x Kong: Supernova', 'Fantasy', 138, 'English', 'PG13', '2027-3-26', 'When crystalline meteors crash to Earth, rookie Monarch employee Jesse Portman realizes they signal a much larger cosmic crisis. She tries to rally Monarch—including Titan veterinarian Trapper—to team up with Godzilla and Kong before the situation spirals into a global cataclysm. Things get worse when Kong becomes infected by an enemy out to destroy Godzilla.', '/cinema_Booking/booking.php/assets/images/posters/godzilla-x-kong-supernova-poster.webp', 'https://youtu.be/7-H5jiGZeTM?si=RWiLFhmgRFJNE0y0', 'Coming Soon'),
('Avengers: Doomsday', 'Action', 150, 'English', 'PG13', '2026-12-17', 'The Avengers return in an epic showdown that unites Earth’s mightiest heroes with the Fantastic Four, the X-Men, the Thunderbolts, and Wakanda. Their greatest threat emerges when Doctor Doom sets his sights on harnessing the reality-altering powers of Franklin Richards, endangering the stability of the multiverse itself.

As the fabric of reality begins to collapse through dangerous “Incursions,” the heroes must rally together, confronting not only Doom’s devastating ambitions but also their own limits as teams from across the Marvel Universe fight side by side.

With battles spanning worlds and alliances tested to the breaking point, the Avengers face a cliffhanger ending that sets the stage for the ultimate confrontation in Avengers: Secret Wars.', '/cinema_Booking/booking.php/assets/images/posters/Avengers-doomsday-poster.webp', 'https://youtu.be/Wb8Tq_HD4E8?si=AgNbrKZDg6cP2-Si', 'Now Showing'),
('The Odyssey', 'Fantasy', 172, 'English', 'PG13', '2026-7-17', 'Following the Trojan War, Odysseus, king of Ithaca, faces a perilous voyage home filled with mythical creatures—including the Cyclops Polyphemus, Sirens, and Calypso—and trials that test his cunning and humanity. Back in Ithaca, Penelope fends off suitors while Telemachus searches for news of his father. After Odysseus returns, fights off the suitors, and survives serious injuries, the film takes a distinct turn: Telemachus is crowned king while Odysseus and Penelope sail away.', '/cinema_Booking/booking.php/assets/images/posters/The-odyssey-poster.jpg', 'https://youtu.be/Mzw2ttJD2qQ?si=L55Xo2OdNjq2nrrh', 'Now Showing'),
('GODZILLA MINUS ZERO', 'Fantasy', 135, 'Japanese', 'PG13', '2026-11-05', 'Set in 1949, the Shikishima family confronts a fresh catastrophe two years after surviving their previous ordeal with the legendary monster.', '/cinema_Booking/booking.php/assets/images/posters/godzilla-minus-zero-poster.jpeg', 'https://youtu.be/pWJjYoqVSjQ?si=GNYU1_hpCUskofSM', 'Now Showing'),
('The Nine Emperor 乩身之九皇大帝', 'Drama', 115, 'Mandarin', 'PG13', '2026-11-26', '究竟是神明降乩，还是邪恶假借神明之名？
九皇诞期间，一场神秘附身事件，揭开一宗被掩盖的死亡真相与骇人阴谋。随着邪恶力量步步逼近，一名虔诚的斗母宫老师傅与失去信仰的儿子，必须放下多年的伤痛，携手揭开真相。
 
 
Are the gods truly present, or is someone using their name to do evil?
 
During the Nine Emperor Gods Festival, a mysterious spirit possession reveals a hidden death and a terrifying conspiracy. As evil forces grow stronger, a devoted temple master and his son, who has lost faith in the gods, must overcome their painful past and work together to uncover the truth.', '/cinema_Booking/booking.php/assets/images/posters/The-Nine-Emperor-Poster.jpg', 'https://youtu.be/bczWfk6tBSc?si=Mg-XrKX12qoEFS4U', 'Now Showing'),
('SPIDER-MAN: BRAND NEW DAY', 'Fantasy', 152, 'English', 'PG13', '2026-07-31', 'Set four years after Spider-Man: No Way Home, Peter Parker operates as a full-time Spider-Man in a world that has forgotten who he is. Watching his old friends move on without him puts mounting pressure on Peter and triggers an uncontrollable physical transformation and mutation as he faces new threats to the city—including a hidden enemy—and crosses paths with the Department of Damage Control.', '/cinema_Booking/booking.php/assets/images/posters/Spider-man-Brand-New-Day-Poster.jpg', 'https://youtu.be/daXaTug8rL4?si=XGfLYa5Z77xXq78V', 'Now Showing'),
('CHAINSAW MAN – THE MOVIE: REZE ARC', 'Horror', 101, 'Japanese', '18', '2025-09-19', 'In a world where devils are born from humanity’s fears, Denji has only ever dreamed of living a simple life, eating good food, finding happiness, and experiencing the warmth of being loved. Then, one rainy afternoon, fate leads him to Reze, a mysterious girl working at a small café. With her disarming smile, playful charm, and unexpected kindness, she offers Denji something he has rarely known—a glimpse of an ordinary life beyond bloodshed and chaos.', '/cinema_Booking/booking.php/assets/images/posters/Chainsaw-Man-The-Movie-Reze-Arc-Poster.webp', 'https://youtu.be/YfJoHSSTvEI?si=L3oJHu2XJXm8rpx7', 'Now Showing'),
('Spider-Man: Beyond the Spider-Verse', 'Action', 137, 'English', 'PG13', '2027-02-14', 'The story picks up where *Spider-Man: Into the Universe* left off: Miles Morales is hunted across dimensions by the Spider-Man League led by Miguel O’Hara. Trapped on Earth-42, home to the spider that bit him, Miles confronts another version of himself—the Prowler—who was never Spider-Man. With his father, Jefferson Davis, in grave danger, Miles must find a way home and fight his fate, while Gwen Stacy leads a reunited Spider-Man team to his rescue.', '/cinema_Booking/booking.php/assets/images/posters/Spider-man-Beyond-The-Spider-Verse-Poster.jpg', 'https://youtu.be/mhqmZsCiAEA?si=prRbf7ZamutXU2Nw', 'Coming Soon');

-- Seed screenings use relative dates so they stay near the install date.
INSERT INTO Showtime (MovieID, HallID, ShowDate, StartTime, BasePrice) VALUES
(1, 6, CURDATE(), '14:00:00', 28.00),
(1, 1, CURDATE(), '19:30:00', 26.00),
(1, 11, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '20:00:00', 28.00),
(1, 15, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '22:00:00', 44.00),
(1, 20, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '17:45:00', 33.00),
(2, 5, CURDATE(), '16:15:00', 30.00),
(2, 30, CURDATE(), '21:00:00', 30.00),
(2, 26, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', 40.00),
(2, 39, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:30:00', 34.00),
(2, 40, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '12:00:00', 35.00),
(3, 30, CURDATE(), '13:00:00', 35.00),
(3, 43, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:45:00', 40.00),
(3, 22, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:30:00', 28.00),
(3, 29, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '14:00:00', 31.00),
(3, 42, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '16:00:00', 43.00),
(4, 19, CURDATE(), '11:30:00', 26.00),
(4, 42, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:00:00', 48.00),
(4, 24, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '11:45:00', 28.00),
(4, 34, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', 31.00),
(4, 12, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:30:00', 26.00),
(5, 2, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '15:00:00', 38.00),
(5, 12, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '18:30:00', 32.00),
(5, 25, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '14:30:00', 33.00),
(5, 32, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '15:00:00', 24.00),
(5, 9, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '20:00:00', 29.00),
(6, 7, CURDATE(), '17:20:00', 28.00),
(6, 9, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '21:45:00', 28.00),
(6, 14, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '13:30:00', 33.00),
(6, 18, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '16:30:00', 28.00),
(6, 23, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '17:00:00', 26.00),
(7, 3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '19:30:00', 35.00),
(7, 8, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:30:00', 30.00),
(7, 13, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '10:30:00', 35.00),
(7, 17, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '11:00:00', 30.00),
(7, 21, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '16:00:00', 42.00),
(8, 4, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '20:45:00', 33.00),
(8, 10, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '22:45:00', 45.00),
(8, 16, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', 45.00),
(8, 27, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:45:00', 28.00),
(8, 31, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '18:45:00', 33.00);

INSERT INTO Food (FoodCode, FoodName, FoodType, FoodQty, FoodPrice, PointsRequired, ExpiryDate) VALUES
('F101', 'Popcorn', 'Snacks', 120, 12.00, 20, '2025-05-20'),
('F102', 'Nachos', 'Snacks', 80, 14.00, 25, '2025-05-18'),
('F103', 'Cheese Pizza', 'Main Course', 45, 18.00, 32, '2025-05-21'),
('F104', 'Chicken Burger', 'Main Course', 30, 16.00, 0, '2025-05-19'),
('F105', 'Coca Cola', 'Beverages', 200, 6.00, 12, '2025-05-25'),
('F106', 'Bottled Water', 'Beverages', 150, 4.00, 0, '2025-05-30');

INSERT INTO Reward (RewardName, RewardType, PointsRequired, Stock, VoucherAmount, VoucherScope) VALUES
('RM10 Food Voucher', 'voucher', 200, 40, 12.00, 'food'),
('Movie Poster Card', 'Collectibles', 150, 25, NULL, 'all'),
('RM10 Ticket Voucher', 'voucher', 400, 20, 10.00, 'tickets');

INSERT INTO Promotion (PromoCode, PromoName, DiscountType, DiscountValue, ValidFrom, ValidTo, Status) VALUES
('CINEMA10', 'Weekend 10% Off', 'percent', 10.00, '2025-01-01', '2027-12-31', 'Active'),
('FNB5', 'Concession RM5 Off', 'fixed', 5.00, '2025-01-01', '2027-12-31', 'Active');
