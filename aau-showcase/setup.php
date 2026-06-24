<?php
$host = "localhost";
$root_user = "root";
$root_pass = "";

// 1. Establish initial connection to MySQL server
$conn = mysqli_connect($host, $root_user, $root_pass);
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// 2. Create the Database if it does not exist
$db_sql = "CREATE DATABASE IF NOT EXISTS aau_showcase";
if (mysqli_query($conn, $db_sql)) {
    echo "Database 'aau_showcase' created or already exists.<br>";
} else {
    die("Error creating database: " . mysqli_error($conn));
}

// Select the database
mysqli_select_db($conn, "aau_showcase");

// 3. Create 'departments' table
$table_depts = "CREATE TABLE IF NOT EXISTS departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
)";
mysqli_query($conn, $table_depts);

// 4. Create 'users' table
$table_users = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(40) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    role ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    department_id INT,
    bio TEXT,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
)";
mysqli_query($conn, $table_users);

// 5. Create 'projects' table
$table_projects = "CREATE TABLE IF NOT EXISTS projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    academic_year YEAR NOT NULL,
    technologies_used VARCHAR(255) NOT NULL,
    document_path VARCHAR(255) NOT NULL,
    screenshot_path VARCHAR(255) NOT NULL,
    view_count INT DEFAULT 0,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    student_id INT,
    department_id INT,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    INDEX (status, department_id, academic_year)
)";
mysqli_query($conn, $table_projects);

// 6. Populate default academic departments
$depts = ["Computer Science", "Information Systems", "Software Engineering", "Electrical and Computer Engineering"];
foreach ($depts as $d) {
    $insert_dept = "INSERT IGNORE INTO departments (name) VALUES ('$d')";
    mysqli_query($conn, $insert_dept);
}

// 7. Insert default Admin account (Username: admin, Password: adminPassword)
// Hashed using SHA1 as defined in Security slides
$admin_user = 'admin';
$admin_pass = sha1('adminPassword');
$admin_email = 'admin@aau.edu.et';

$check_admin = mysqli_query($conn, "SELECT id FROM users WHERE username = 'admin'");
if (mysqli_num_rows($check_admin) == 0) {
    $insert_admin = "INSERT INTO users (username, password, email, role) VALUES ('$admin_user', '$admin_pass', '$admin_email', 'admin')";
    mysqli_query($conn, $insert_admin);
    echo "Default Admin user created successfully (Username: admin, Password: adminPassword).<br>";
}

echo "Database environment setup is complete.";
mysqli_close($conn);
?><?php
$host = "localhost";
$root_user = "root";
$root_pass = "";

$conn = mysqli_connect($host, $root_user, $root_pass);
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

$db_sql = "CREATE DATABASE IF NOT EXISTS aau_showcase";
mysqli_query($conn, $db_sql);
mysqli_select_db($conn, "aau_showcase");

$table_depts = "CREATE TABLE IF NOT EXISTS departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
)";
mysqli_query($conn, $table_depts);

$table_users = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(40) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    role ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    department_id INT,
    bio TEXT,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
)";
mysqli_query($conn, $table_users);

// Projects schema table updated to natively include github_link
$table_projects = "CREATE TABLE IF NOT EXISTS projects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    academic_year YEAR NOT NULL,
    technologies_used VARCHAR(255) NOT NULL,
    document_path VARCHAR(255) NOT NULL,
    screenshot_path VARCHAR(255) NOT NULL,
    github_link VARCHAR(255) NULL,
    view_count INT DEFAULT 0,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    student_id INT,
    department_id INT,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    INDEX (status, department_id, academic_year)
)";
mysqli_query($conn, $table_projects);

$depts = ["Computer Science", "Information Systems", "Software Engineering", "Electrical and Computer Engineering"];
foreach ($depts as $d) {
    mysqli_query($conn, "INSERT IGNORE INTO departments (name) VALUES ('$d')");
}

$admin_user = 'admin';
$admin_pass = sha1('adminPassword');
$admin_email = 'admin@aau.edu.et';

$check_admin = mysqli_query($conn, "SELECT id FROM users WHERE username = 'admin'");
if (mysqli_num_rows($check_admin) == 0) {
    $insert_admin = "INSERT INTO users (username, password, email, role) VALUES ('$admin_user', '$admin_pass', '$admin_email', 'admin')";
    mysqli_query($conn, $insert_admin);
}

echo "Database environment schema baseline successfully updated.";
mysqli_close($conn);
?>