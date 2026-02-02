<?php
/**
 * Sample PHP File
 *
 * @author John Doe
 * @license MIT
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root'); // Default user

/*
 * Connect to database
 * Returns connection object
 */
function connect() {
    // TODO: Implement error handling
    return new mysqli(DB_HOST, DB_USER, '', 'test');
}

// Main execution
$conn = connect(); // Get database connection