<?php
/**
 *
 * Licensed to the Apache Software Foundation (ASF) under one
 * or more contributor license agreements.  See the NOTICE file
 * distributed with this work for additional information
 * regarding copyright ownership.  The ASF licenses this file
 * to you under the Apache License, Version 2.0 (the
 * "License"); you may not use this file except in compliance
 * with the License.  You may obtain a copy of the License at
 *
 *   http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing,
 * software distributed under the License is distributed on an
 * "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY
 * KIND, either express or implied.  See the License for the
 * specific language governing permissions and limitations
 * under the License.
 *
 * @license http://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
 * @version //autogentag//
 * @filesource
 * @package Mail
 * @subpackage Tests
 */

/**
 * Starts the scripted POP3 server of fake_pop3_server.php in a child process
 * and gives access to what it recorded.
 *
 * @package Mail
 * @subpackage Tests
 */
class ezcMailFakePop3Server
{
    /**
     * The TCP port the server listens on (127.0.0.1).
     *
     * @var int
     */
    public $port;

    private $process;
    private $stdin;
    private $stdout;
    private $result = null;

    /**
     * Starts the server with the configuration $config (see
     * fake_pop3_server.php for the keys) and waits until it listens.
     *
     * @param array $config
     */
    public function __construct( array $config )
    {
        $descriptors = array(
            0 => array( 'pipe', 'r' ),
            1 => array( 'pipe', 'w' ),
            2 => array( 'file', '/dev/null', 'w' )
        );
        $command = array( PHP_BINARY, __DIR__ . '/fake_pop3_server.php', json_encode( $config ) );
        if ( PHP_VERSION_ID >= 70400 )
        {
            $this->process = proc_open( $command, $descriptors, $pipes );
        }
        else
        {
            $line = implode( ' ', array_map( 'escapeshellarg', $command ) );
            $this->process = proc_open( $line, $descriptors, $pipes );
        }
        if ( !is_resource( $this->process ) )
        {
            throw new RuntimeException( 'Could not start the fake POP3 server' );
        }
        $this->stdin = $pipes[0];
        $this->stdout = $pipes[1];

        $line = fgets( $this->stdout );
        if ( $line === false || strpos( $line, 'PORT ' ) !== 0 )
        {
            $this->stop();
            throw new RuntimeException( 'The fake POP3 server did not report a port: ' . var_export( $line, true ) );
        }
        $this->port = (int) substr( $line, 5 );
    }

    /**
     * Stops the server and collects its log and state. Safe to call twice.
     */
    public function stop()
    {
        if ( $this->process === null )
        {
            return;
        }
        // The server ends when its stdin closes, even if the client is still connected.
        fclose( $this->stdin );
        $output = stream_get_contents( $this->stdout );
        fclose( $this->stdout );
        proc_close( $this->process );
        $this->process = null;
        $this->result = json_decode( trim( (string) $output ), true );
        if ( !is_array( $this->result ) )
        {
            $this->result = array( 'log' => array(), 'state' => array() );
        }
    }

    /**
     * Returns every command line the server received.
     *
     * @return array(string)
     */
    public function received()
    {
        $this->stop();
        return $this->result['log'];
    }

    /**
     * Returns the received command lines (same as received(); POP3 has no tags).
     *
     * @return array(string)
     */
    public function commands()
    {
        return $this->received();
    }

    /**
     * Returns the final state: array( 'messages' => array( array( 'uid',
     * 'raw' ) ) ).
     *
     * @return array
     */
    public function state()
    {
        $this->stop();
        return $this->result['state'];
    }

    public function __destruct()
    {
        $this->stop();
    }
}

/**
 * Base class for tests that talk to the scripted POP3 server.
 *
 * @package Mail
 * @subpackage Tests
 */
abstract class ezcMailTransportPop3LocalTestCase extends ezcTestCase
{
    const USER = 'user@example.com';
    const PASSWORD = 'secret-test';

    private $servers = array();

    protected function tearDown(): void
    {
        foreach ( $this->servers as $server )
        {
            $server->stop();
        }
        $this->servers = array();
        parent::tearDown();
    }

    /**
     * Starts a server with $config and stops it again in tearDown().
     *
     * @param array $config
     * @return ezcMailFakePop3Server
     */
    protected function startServer( array $config )
    {
        $server = new ezcMailFakePop3Server( $config );
        $this->servers[] = $server;
        return $server;
    }

    /**
     * Returns a transport connected to $server, not yet authenticated.
     *
     * @param ezcMailFakePop3Server $server
     * @param array $options
     * @return ezcMailPop3Transport
     */
    protected function createTransport( ezcMailFakePop3Server $server, array $options = array() )
    {
        $options = array_merge( array( 'timeout' => 5 ), $options );
        return new ezcMailPop3Transport( '127.0.0.1', $server->port, $options );
    }

    /**
     * Returns the raw text of a small message.
     *
     * @param string $subject
     * @param string $body
     * @return string
     */
    protected function rawMessage( $subject, $body )
    {
        return "From: Sender <sender@example.org>\r\n"
            . "To: Receiver <user@example.com>\r\n"
            . "Subject: {$subject}\r\n"
            . "Message-ID: <" . md5( $subject ) . "@example.org>\r\n"
            . "Date: Mon, 02 Nov 2026 10:00:00 +0000\r\n"
            . "\r\n"
            . "{$body}\r\n";
    }

    /**
     * Returns a server configuration with one account and two messages
     * (UIDs "uid-a" and "uid-b"). Other keys can be added through $extra.
     *
     * @param array $extra
     * @return array
     */
    protected function mailboxConfig( array $extra = array() )
    {
        return array_merge( array(
            'users' => array( self::USER => self::PASSWORD ),
            'messages' => array(
                array( 'uid' => 'uid-a', 'raw' => $this->rawMessage( 'First', 'Body one' ) ),
                array( 'uid' => 'uid-b', 'raw' => $this->rawMessage( 'Second', 'Body two' ) )
            )
        ), $extra );
    }
}
