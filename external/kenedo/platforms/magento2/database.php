<?php
defined('CB_VALID_ENTRY') or die();

class KenedoDatabaseMagento2 extends KenedoDatabase {

	/**
	 * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
	 * @return bool
	 */
	function changeConnection($connection) {

		if (is_a($this->link , 'mysqli') || is_resource($this->link)) {
			mysqli_close($this->link);
		}

		$config = $connection->getConfig();

		$objectManager = \Magento\Framework\App\ObjectManager::getInstance();
		/**
		 * @var \Magento\Framework\App\DeploymentConfig $deploymentConfig
		 */
		$deploymentConfig = $objectManager->get('Magento\Framework\App\DeploymentConfig');
		$prefix = $deploymentConfig->get('db/table_prefix');

		$this->hostname = $config['host'];
		$this->username = $config['username'];
		$this->password = $config['password'];
		$this->database = $config['dbname'];
		$this->prefix = $prefix;

		if (strpos($this->hostname,':') !== false) {
			$ex = explode(':', $this->hostname);
			$this->hostname = $ex[0];
			if (is_numeric($ex[1])) {
				$this->port = $ex[1];
			}
			else {
				$this->socket = $ex[1];
			}
		}

		$this->link = mysqli_connect( $this->hostname, $this->username, $this->password, $this->database, $this->port, $this->socket );

		if ($this->link == false) {
			$internalLogMessage = 'Could not establish a connection to the database. Connection error message is "'.mysqli_connect_error().'".';
			KLog::log($internalLogMessage,'db_error');
			KLog::log($internalLogMessage,'error', 'Could not establish a connection to the database. Check the configbox error log file for more information.');
			return false;
		}

		// ConfigBox's OWN connection (not Magento's session), so this scopes to ConfigBox queries.
		// Same explicit MySQL 8.0 default modes as KenedoDatabase::connect() - see the comment there.
		// time_zone '+00:00' like KenedoDatabase::connect(): stored times are UTC, so NOW() must be too.
		$query = "SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', time_zone = '+00:00';";
		$this->setQuery($query);
		$this->query();

		// utf8mb4, matching KenedoDatabase: mysql's "utf8" is utf8mb3 and rejects every four-byte
		// character (emoji, much CJK) on write, against tables that are utf8mb4.
		mysqli_set_charset($this->link, "utf8mb4");

		return true;

	}

}