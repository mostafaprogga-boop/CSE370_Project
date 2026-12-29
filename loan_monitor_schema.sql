-- Run once before using admin_loan_monitor.php.
ALTER TABLE Loan
    ADD COLUMN is_void TINYINT(1) NOT NULL DEFAULT 0;
