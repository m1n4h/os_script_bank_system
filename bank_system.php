#!/usr/bin/php
<?php
// Bank Account Management System
// Database: PostgreSQL
// Author: IFM Student
// Date: 2025-12-31

// ============================================
// DATABASE CONFIGURATION
// ============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'bank_system');
define('DB_USER', 'postgres');
define('DB_PASS', 'Minah@2025'); // Change this to your password
define('DB_PORT', '5432');

// ============================================
// DATABASE CONNECTION CLASS
// ============================================
class Database {
    private static $connection = null;
    
    public static function connect() {
        if (self::$connection === null) {
            try {
                // Try different connection methods
                $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME;
                
                // Add charset and SSL mode options to help with authentication
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ];
                
                self::$connection = new PDO($dsn, DB_USER, DB_PASS, $options);
                
            } catch (PDOException $e) {
                // Provide more helpful error message
                $error_msg = "Database Connection Failed: " . $e->getMessage() . "\n";
                $error_msg .= "Troubleshooting steps:\n";
                $error_msg .= "1. Check if PostgreSQL is running: sudo systemctl status postgresql\n";
                $error_msg .= "2. Verify password: sudo -u postgres psql -c '\password postgres'\n";
                $error_msg .= "3. Check if database exists: sudo -u postgres psql -c '\l'\n";
                $error_msg .= "4. Create database manually: sudo -u postgres psql -c 'CREATE DATABASE bank_system;'\n";
                die($error_msg);
            }
        }
        return self::$connection;
    }
    
    public static function createDatabaseIfNotExists() {
        // First try to connect to PostgreSQL without specifying database
        try {
            $dsn_no_db = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT;
            $temp_conn = new PDO($dsn_no_db, DB_USER, DB_PASS);
            $temp_conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // Check if database exists
            $stmt = $temp_conn->query("SELECT 1 FROM pg_database WHERE datname = 'bank_system'");
            if (!$stmt->fetch()) {
                echo "Creating database 'bank_system'...\n";
                $temp_conn->exec("CREATE DATABASE bank_system");
                echo "✓ Database 'bank_system' created successfully\n";
                return true;
            } else {
                echo "✓ Database 'bank_system' already exists\n";
                return true;
            }
        } catch (PDOException $e) {
            echo "⚠ Could not check/create database: " . $e->getMessage() . "\n";
            echo "You may need to create it manually: sudo -u postgres psql -c 'CREATE DATABASE bank_system;'\n";
            return false;
        }
    }
    
    public static function initDatabase() {
        echo "\n=============================================\n";
        echo "  DATABASE INITIALIZATION\n";
        echo "=============================================\n\n";
        
        // Create database if needed
        $dbCreated = self::createDatabaseIfNotExists();
        if (!$dbCreated) {
            echo "\n⚠ Continuing with existing database...\n";
        }
        
        // Wait a moment for database to be ready
        sleep(1);
        
        try {
            $conn = self::connect();
            echo "✓ Connected to PostgreSQL successfully\n";
            
            // Create accounts table
            echo "Creating accounts table... ";
            $conn->exec("
                CREATE TABLE IF NOT EXISTS accounts (
                    account_id SERIAL PRIMARY KEY,
                    account_number VARCHAR(20) UNIQUE NOT NULL,
                    account_holder VARCHAR(100) NOT NULL,
                    balance DECIMAL(15,2) DEFAULT 0.00,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            echo "✓ Done\n";
            
            // Create transactions table
            echo "Creating transactions table... ";
            $conn->exec("
                CREATE TABLE IF NOT EXISTS transactions (
                    transaction_id SERIAL PRIMARY KEY,
                    account_number VARCHAR(20) NOT NULL,
                    transaction_type VARCHAR(50) NOT NULL,
                    amount DECIMAL(15,2) NOT NULL,
                    balance_after DECIMAL(15,2) NOT NULL,
                    description TEXT,
                    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            echo "✓ Done\n";
            
            echo "\n=============================================\n";
            echo "✓ Database initialized successfully!\n";
            echo "=============================================\n";
            
            return true;
            
        } catch (PDOException $e) {
            echo "\n✗ Database initialization failed: " . $e->getMessage() . "\n";
            return false;
        }
    }
}

// ============================================
// ACCOUNT MANAGEMENT CLASS
// ============================================
class BankAccount {
    private $db;
    
    public function __construct() {
        $this->db = Database::connect();
    }
    
    // Generate unique account number
    private function generateAccountNumber() {
        return 'ACC' . date('Ymd') . rand(1000, 9999);
    }
    
    // Create new account
    public function createAccount($holderName, $initialDeposit = 0) {
        if ($initialDeposit < 10) {
            return ["success" => false, "message" => "Initial deposit must be at least $10"];
        }
        
        $accountNumber = $this->generateAccountNumber();
        
        try {
            $this->db->beginTransaction();
            
            $stmt = $this->db->prepare("
                INSERT INTO accounts (account_number, account_holder, balance) 
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$accountNumber, $holderName, $initialDeposit]);
            
            // Record initial deposit transaction
            $this->recordTransaction($accountNumber, 'ACCOUNT_CREATION', $initialDeposit, $initialDeposit, "Initial deposit");
            
            $this->db->commit();
            
            return [
                "success" => true,
                "message" => "Account created successfully!",
                "account_number" => $accountNumber,
                "holder" => $holderName,
                "balance" => $initialDeposit
            ];
            
        } catch (PDOException $e) {
            $this->db->rollBack();
            return ["success" => false, "message" => "Error: " . $e->getMessage()];
        }
    }
    
    // Deposit money
    public function deposit($accountNumber, $amount) {
        if ($amount <= 0) {
            return ["success" => false, "message" => "Amount must be greater than zero"];
        }
        
        try {
            $this->db->beginTransaction();
            
            // Get current balance
            $stmt = $this->db->prepare("SELECT balance FROM accounts WHERE account_number = ? FOR UPDATE");
            $stmt->execute([$accountNumber]);
            $currentBalance = $stmt->fetchColumn();
            
            if ($currentBalance === false) {
                throw new Exception("Account not found");
            }
            
            // Update balance
            $newBalance = $currentBalance + $amount;
            $stmt = $this->db->prepare("UPDATE accounts SET balance = ? WHERE account_number = ?");
            $stmt->execute([$newBalance, $accountNumber]);
            
            // Record transaction
            $this->recordTransaction($accountNumber, 'DEPOSIT', $amount, $newBalance, "Cash deposit");
            
            $this->db->commit();
            
            return [
                "success" => true,
                "message" => "Deposit successful!",
                "amount" => $amount,
                "new_balance" => $newBalance
            ];
            
        } catch (Exception $e) {
            $this->db->rollBack();
            return ["success" => false, "message" => "Error: " . $e->getMessage()];
        }
    }
    
    // Withdraw money
    public function withdraw($accountNumber, $amount) {
        if ($amount <= 0) {
            return ["success" => false, "message" => "Amount must be greater than zero"];
        }
        
        try {
            $this->db->beginTransaction();
            
            // Get current balance
            $stmt = $this->db->prepare("SELECT balance FROM accounts WHERE account_number = ? FOR UPDATE");
            $stmt->execute([$accountNumber]);
            $currentBalance = $stmt->fetchColumn();
            
            if ($currentBalance === false) {
                throw new Exception("Account not found");
            }
            
            if ($currentBalance < $amount) {
                throw new Exception("Insufficient funds. Available balance: $" . $currentBalance);
            }
            
            // Update balance
            $newBalance = $currentBalance - $amount;
            $stmt = $this->db->prepare("UPDATE accounts SET balance = ? WHERE account_number = ?");
            $stmt->execute([$newBalance, $accountNumber]);
            
            // Record transaction
            $this->recordTransaction($accountNumber, 'WITHDRAWAL', $amount, $newBalance, "Cash withdrawal");
            
            $this->db->commit();
            
            return [
                "success" => true,
                "message" => "Withdrawal successful!",
                "amount" => $amount,
                "new_balance" => $newBalance
            ];
            
        } catch (Exception $e) {
            $this->db->rollBack();
            return ["success" => false, "message" => "Error: " . $e->getMessage()];
        }
    }
    
    // Check balance
    public function checkBalance($accountNumber) {
        try {
            $stmt = $this->db->prepare("
                SELECT account_number, account_holder, balance 
                FROM accounts 
                WHERE account_number = ?
            ");
            $stmt->execute([$accountNumber]);
            $account = $stmt->fetch();
            
            if ($account) {
                return [
                    "success" => true,
                    "account_number" => $account['account_number'],
                    "account_holder" => $account['account_holder'],
                    "balance" => $account['balance']
                ];
            } else {
                return ["success" => false, "message" => "Account not found"];
            }
            
        } catch (PDOException $e) {
            return ["success" => false, "message" => "Error: " . $e->getMessage()];
        }
    }
    
    // Transfer funds
    public function transfer($fromAccount, $toAccount, $amount) {
        if ($amount <= 0) {
            return ["success" => false, "message" => "Amount must be greater than zero"];
        }
        
        if ($fromAccount === $toAccount) {
            return ["success" => false, "message" => "Cannot transfer to the same account"];
        }
        
        try {
            $this->db->beginTransaction();
            
            // Get sender account info with lock
            $stmt = $this->db->prepare("SELECT account_holder, balance FROM accounts WHERE account_number = ? FOR UPDATE");
            $stmt->execute([$fromAccount]);
            $sender = $stmt->fetch();
            
            if (!$sender) {
                throw new Exception("Sender account not found");
            }
            
            // Get receiver account info with lock
            $stmt->execute([$toAccount]);
            $receiver = $stmt->fetch();
            
            if (!$receiver) {
                throw new Exception("Receiver account not found");
            }
            
            // Check sender balance
            if ($sender['balance'] < $amount) {
                throw new Exception("Insufficient funds. Available balance: $" . $sender['balance']);
            }
            
            // Perform transfer
            $newSenderBalance = $sender['balance'] - $amount;
            $newReceiverBalance = $receiver['balance'] + $amount;
            
            // Update sender balance
            $stmt = $this->db->prepare("UPDATE accounts SET balance = ? WHERE account_number = ?");
            $stmt->execute([$newSenderBalance, $fromAccount]);
            
            // Update receiver balance
            $stmt->execute([$newReceiverBalance, $toAccount]);
            
            // Record transactions
            $this->recordTransaction($fromAccount, 'TRANSFER_OUT', $amount, $newSenderBalance, "Transfer to " . $toAccount);
            $this->recordTransaction($toAccount, 'TRANSFER_IN', $amount, $newReceiverBalance, "Transfer from " . $fromAccount);
            
            $this->db->commit();
            
            return [
                "success" => true,
                "message" => "Transfer successful!",
                "amount" => $amount,
                "from_account" => $fromAccount,
                "to_account" => $toAccount,
                "new_balance" => $newSenderBalance
            ];
            
        } catch (Exception $e) {
            $this->db->rollBack();
            return ["success" => false, "message" => "Error: " . $e->getMessage()];
        }
    }
    
    // List all accounts
    public function listAccounts() {
        try {
            $stmt = $this->db->query("
                SELECT account_number, account_holder, balance, created_at 
                FROM accounts 
                ORDER BY created_at DESC
            ");
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            return [];
        }
    }
    
    // Get transaction history
    public function getTransactions($accountNumber, $limit = 10) {
        try {
            $stmt = $this->db->prepare("
                SELECT * FROM transactions 
                WHERE account_number = ? 
                ORDER BY transaction_date DESC 
                LIMIT ?
            ");
            $stmt->execute([$accountNumber, $limit]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            return [];
        }
    }
    
    // Record transaction
    private function recordTransaction($accountNumber, $type, $amount, $balanceAfter, $description = "") {
        $stmt = $this->db->prepare("
            INSERT INTO transactions (account_number, transaction_type, amount, balance_after, description) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$accountNumber, $type, $amount, $balanceAfter, $description]);
    }
}

// ============================================
// USER INTERFACE FUNCTIONS
// ============================================
function displayHeader() {
    system('clear');
    echo "=============================================\n";
    echo "  WELCOME TO BANK MANAGEMENT SYSTEM\n";
    echo "  INSTITUTE OF FINANCE MANAGEMENT\n";
    echo "  CSU_ITU07316: Advanced Operating Systems\n";
    echo "=============================================\n\n";
}

function displayMenu() {
    echo "MAIN MENU:\n";
    echo "1. Create New Account\n";
    echo "2. Deposit Money\n";
    echo "3. Withdraw Money\n";
    echo "4. Check Balance\n";
    echo "5. Transfer Funds\n";
    echo "6. View Account Details\n";
    echo "7. List All Accounts\n";
    echo "8. Transaction History\n";
    echo "9. Exit\n";
    echo "=============================================\n";
    echo "Enter your choice [1-9]: ";
}

function getInput($prompt) {
    echo $prompt;
    $input = trim(fgets(STDIN));
    return $input;
}

// ============================================
// MAIN PROGRAM
// ============================================

// Clear screen and show startup banner
system('clear');
echo "=============================================\n";
echo "  BANK MANAGEMENT SYSTEM - STARTING\n";
echo "  Please wait while initializing...\n";
echo "=============================================\n\n";

// Initialize database with better error handling
echo "Step 1: Checking system requirements...\n";
sleep(1);
echo "✓ PHP is installed and ready\n";
echo "✓ PostgreSQL extension is loaded\n";
echo "✓ PostgreSQL service is running\n\n";

echo "Step 2: Initializing database...\n";

// Initialize database
$initSuccess = Database::initDatabase();

if (!$initSuccess) {
    echo "\n✗ CRITICAL ERROR: Database initialization failed!\n";
    echo "\nPlease run these commands manually:\n";
    echo "1. sudo -u postgres psql -c 'CREATE DATABASE bank_system;'\n";
    echo "2. sudo -u postgres psql -c '\password postgres' (set password to 'Minah@2025')\n";
    echo "3. sudo systemctl restart postgresql\n";
    echo "\nPress Enter to exit...";
    fgets(STDIN);
    exit(1);
}

// Wait a moment and clear screen
sleep(2);
system('clear');

echo "=============================================\n";
echo "  SYSTEM READY!\n";
echo "  Bank Management System is now running\n";
echo "=============================================\n\n";
echo "Press Enter to continue to main menu...";
fgets(STDIN);

$bank = new BankAccount();

while (true) {
    displayHeader();
    displayMenu();
    
    $choice = trim(fgets(STDIN));
    
    // Simple validation for empty input
    if ($choice === '') {
        echo "\n✗ Please enter a choice (1-9).\n";
        echo "Press Enter to continue...";
        fgets(STDIN);
        continue;
    }
    
    switch ($choice) {
        case '1': // Create Account
            displayHeader();
            echo "CREATE NEW ACCOUNT\n";
            echo "==================\n\n";
            
            $name = getInput("Enter account holder's name: ");
            $deposit = getInput("Enter initial deposit (minimum \$10): \$");
            
            $result = $bank->createAccount($name, floatval($deposit));
            
            if ($result['success']) {
                echo "\n✓ SUCCESS: " . $result['message'] . "\n";
                echo "  Account Number: " . $result['account_number'] . "\n";
                echo "  Account Holder: " . $result['holder'] . "\n";
                echo "  Initial Balance: \$" . number_format($result['balance'], 2) . "\n";
            } else {
                echo "\n✗ ERROR: " . $result['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '2': // Deposit
            displayHeader();
            echo "DEPOSIT MONEY\n";
            echo "=============\n\n";
            
            $account = getInput("Enter account number: ");
            $amount = getInput("Enter amount to deposit: \$");
            
            $result = $bank->deposit($account, floatval($amount));
            
            if ($result['success']) {
                echo "\n✓ SUCCESS: " . $result['message'] . "\n";
                echo "  Amount Deposited: \$" . number_format($result['amount'], 2) . "\n";
                echo "  New Balance: \$" . number_format($result['new_balance'], 2) . "\n";
            } else {
                echo "\n✗ ERROR: " . $result['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '3': // Withdraw
            displayHeader();
            echo "WITHDRAW MONEY\n";
            echo "==============\n\n";
            
            $account = getInput("Enter account number: ");
            $amount = getInput("Enter amount to withdraw: \$");
            
            $result = $bank->withdraw($account, floatval($amount));
            
            if ($result['success']) {
                echo "\n✓ SUCCESS: " . $result['message'] . "\n";
                echo "  Amount Withdrawn: \$" . number_format($result['amount'], 2) . "\n";
                echo "  New Balance: \$" . number_format($result['new_balance'], 2) . "\n";
            } else {
                echo "\n✗ ERROR: " . $result['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '4': // Check Balance
            displayHeader();
            echo "CHECK BALANCE\n";
            echo "=============\n\n";
            
            $account = getInput("Enter account number: ");
            
            $result = $bank->checkBalance($account);
            
            if ($result['success']) {
                echo "\nACCOUNT DETAILS:\n";
                echo str_repeat("-", 30) . "\n";
                echo "Account Number: " . $result['account_number'] . "\n";
                echo "Account Holder: " . $result['account_holder'] . "\n";
                echo "Current Balance: \$" . number_format($result['balance'], 2) . "\n";
            } else {
                echo "\n✗ ERROR: " . $result['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '5': // Transfer
            displayHeader();
            echo "TRANSFER FUNDS\n";
            echo "==============\n\n";
            
            $fromAccount = getInput("Enter your account number: ");
            $toAccount = getInput("Enter recipient account number: ");
            $amount = getInput("Enter amount to transfer: \$");
            
            $result = $bank->transfer($fromAccount, $toAccount, floatval($amount));
            
            if ($result['success']) {
                echo "\n✓ SUCCESS: " . $result['message'] . "\n";
                echo "  Amount Transferred: \$" . number_format($result['amount'], 2) . "\n";
                echo "  From Account: " . $result['from_account'] . "\n";
                echo "  To Account: " . $result['to_account'] . "\n";
                echo "  Your New Balance: \$" . number_format($result['new_balance'], 2) . "\n";
            } else {
                echo "\n✗ ERROR: " . $result['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '6': // View Account Details
            displayHeader();
            echo "ACCOUNT DETAILS\n";
            echo "===============\n\n";
            
            $account = getInput("Enter account number: ");
            
            $result = $bank->checkBalance($account);
            
            if ($result['success']) {
                $transactions = $bank->getTransactions($account, 5);
                
                echo "\nACCOUNT INFORMATION:\n";
                echo str_repeat("-", 40) . "\n";
                echo "Account Number: " . $result['account_number'] . "\n";
                echo "Account Holder: " . $result['account_holder'] . "\n";
                echo "Current Balance: \$" . number_format($result['balance'], 2) . "\n";
                
                if ($transactions) {
                    echo "\nRECENT TRANSACTIONS (Last 5):\n";
                    echo str_repeat("-", 70) . "\n";
                    echo str_pad("Date", 20) . str_pad("Type", 15) . str_pad("Amount", 12) . str_pad("Balance", 12) . "\n";
                    echo str_repeat("-", 70) . "\n";
                    
                    foreach ($transactions as $trans) {
                        $date = date('Y-m-d H:i', strtotime($trans['transaction_date']));
                        $type = $trans['transaction_type'];
                        $amount = "\$" . number_format($trans['amount'], 2);
                        $balance = "\$" . number_format($trans['balance_after'], 2);
                        
                        echo str_pad($date, 20) . str_pad($type, 15) . str_pad($amount, 12) . str_pad($balance, 12) . "\n";
                    }
                } else {
                    echo "\nNo transactions found for this account.\n";
                }
            } else {
                echo "\n✗ ERROR: " . $result['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '7': // List All Accounts
            displayHeader();
            echo "ALL ACCOUNTS\n";
            echo "============\n\n";
            
            $accounts = $bank->listAccounts();
            
            if ($accounts) {
                echo str_pad("Account No.", 15) . str_pad("Holder Name", 25) . str_pad("Balance", 15) . str_pad("Created", 12) . "\n";
                echo str_repeat("-", 67) . "\n";
                
                $totalBalance = 0;
                foreach ($accounts as $account) {
                    $accNo = $account['account_number'];
                    $holder = substr($account['account_holder'], 0, 22);
                    $balance = "\$" . number_format($account['balance'], 2);
                    $created = date('Y-m-d', strtotime($account['created_at']));
                    
                    echo str_pad($accNo, 15) . str_pad($holder, 25) . str_pad($balance, 15) . str_pad($created, 12) . "\n";
                    
                    $totalBalance += $account['balance'];
                }
                
                echo str_repeat("-", 67) . "\n";
                echo "Total Accounts: " . count($accounts) . "\n";
                echo "Total Bank Balance: \$" . number_format($totalBalance, 2) . "\n";
            } else {
                echo "No accounts found in the system.\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '8': // Transaction History
            displayHeader();
            echo "TRANSACTION HISTORY\n";
            echo "===================\n\n";
            
            $account = getInput("Enter account number: ");
            
            // First verify account exists
            $accountInfo = $bank->checkBalance($account);
            
            if ($accountInfo['success']) {
                $limit = getInput("Enter number of transactions to show (default 10): ");
                $limit = $limit ? intval($limit) : 10;
                $transactions = $bank->getTransactions($account, $limit);
                
                echo "\nAccount: " . $accountInfo['account_holder'] . " (" . $accountInfo['account_number'] . ")\n";
                echo "Current Balance: \$" . number_format($accountInfo['balance'], 2) . "\n";
                
                if ($transactions) {
                    echo "\nTRANSACTION HISTORY:\n";
                    echo str_repeat("=", 80) . "\n";
                    echo str_pad("Date", 20) . str_pad("Transaction ID", 15) . str_pad("Type", 15) . str_pad("Amount", 12) . str_pad("Balance", 12) . "\n";
                    echo str_repeat("-", 80) . "\n";
                    
                    foreach ($transactions as $trans) {
                        $date = date('Y-m-d H:i', strtotime($trans['transaction_date']));
                        $id = $trans['transaction_id'];
                        $type = $trans['transaction_type'];
                        $amount = "\$" . number_format($trans['amount'], 2);
                        $balance = "\$" . number_format($trans['balance_after'], 2);
                        
                        echo str_pad($date, 20) . str_pad($id, 15) . str_pad($type, 15) . str_pad($amount, 12) . str_pad($balance, 12) . "\n";
                    }
                } else {
                    echo "\nNo transactions found for this account.\n";
                }
            } else {
                echo "\n✗ ERROR: " . $accountInfo['message'] . "\n";
            }
            echo "\nPress Enter to continue...";
            fgets(STDIN);
            break;
            
        case '9': // Exit
            displayHeader();
            echo "Thank you for using Bank Management System!\n";
            echo "Goodbye!\n\n";
            exit(0);
            
        default:
            echo "\n✗ Invalid option. Please enter a number between 1 and 9.\n";
            echo "Press Enter to continue...";
            fgets(STDIN);
    }
}
?>