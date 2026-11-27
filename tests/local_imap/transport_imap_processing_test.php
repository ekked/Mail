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

require_once __DIR__ . '/fake_imap_test_case.php';

/**
 * Tests for the values of the selected mailbox of ezcMailImapTransport.
 *
 * @package Mail
 * @subpackage Tests
 */
class ezcMailTransportImapProcessingTest extends ezcMailTransportImapLocalTestCase
{
    public function testValuesOfSelectedMailbox()
    {
        $config = $this->mailboxConfig();
        $config['mailboxes']['INBOX']['uidnext'] = 42;
        $config['mailboxes']['INBOX']['messages'][] = array( 'uid' => 9, 'flags' => array(), 'raw' => $this->rawMessage( 'Third', 'Body three' ) );
        $imap = $this->createTransport( $this->startServer( $config ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );

        $this->assertSame( 1700000000, $imap->uidValidity );
        $this->assertSame( 42, $imap->uidNext );
        $this->assertSame( 3, $imap->messageCount );
        $this->assertTrue( isset( $imap->uidValidity ) );
        $this->assertTrue( isset( $imap->uidNext ) );
        $this->assertTrue( isset( $imap->messageCount ) );
    }

    public function testValuesOfMailboxSelectedReadOnly()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX', true );

        $this->assertSame( 1700000000, $imap->uidValidity );
        $this->assertSame( 8, $imap->uidNext );
        $this->assertSame( 2, $imap->messageCount );
    }

    public function testRecreatedMailboxAnnouncesNewUidValidity()
    {
        $config = $this->mailboxConfig();
        $config['mailboxes']['Work'] = array( 'uidvalidity' => 1600000000, 'uidnext' => 5, 'messages' => array() );
        $imap = $this->createTransport( $this->startServer( $config ) );
        $imap->authenticate( self::USER, self::PASSWORD );

        $imap->selectMailbox( 'Work' );
        $this->assertSame( 1600000000, $imap->uidValidity );
        $this->assertSame( 5, $imap->uidNext );

        $imap->selectMailbox( 'INBOX' );
        $imap->deleteMailbox( 'Work' );
        $imap->createMailbox( 'Work' );
        $imap->selectMailbox( 'Work' );

        $this->assertNotSame( 1600000000, $imap->uidValidity );
        $this->assertIsInt( $imap->uidValidity );
        $this->assertSame( 1, $imap->uidNext );
        $this->assertSame( 0, $imap->messageCount );
    }

    public function testNoValuesWithoutSelectedMailbox()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $this->assertNull( $imap->uidValidity );
        $this->assertNull( $imap->uidNext );
        $this->assertNull( $imap->messageCount );
        $this->assertFalse( isset( $imap->uidValidity ) );
        $this->assertFalse( isset( $imap->uidNext ) );
        $this->assertFalse( isset( $imap->messageCount ) );

        $imap->authenticate( self::USER, self::PASSWORD );
        $this->assertNull( $imap->uidValidity );
    }

    public function testFailedSelectionClearsValues()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );
        $this->assertSame( 1700000000, $imap->uidValidity );

        try
        {
            $imap->selectMailbox( 'Missing' );
            $this->fail( 'Expected exception not thrown' );
        }
        catch ( ezcMailTransportException $e )
        {
        }
        $this->assertNull( $imap->uidValidity );
        $this->assertNull( $imap->uidNext );
        $this->assertNull( $imap->messageCount );
        $this->assertFalse( isset( $imap->messageCount ) );
    }

    public function testDisconnectClearsValues()
    {
        $imap = $this->createTransport( $this->startServer( $this->mailboxConfig() ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );
        $this->assertSame( 2, $imap->messageCount );

        $imap->disconnect();
        $this->assertNull( $imap->uidValidity );
        $this->assertNull( $imap->uidNext );
        $this->assertNull( $imap->messageCount );
    }

    protected function moveConfig( $capabilities, $archive = true )
    {
        $config = $this->mailboxConfig( array( 'capabilities' => $capabilities ) );
        if ( $archive )
        {
            $config['mailboxes']['Archive'] = array( 'uidvalidity' => 1, 'uidnext' => 1, 'messages' => array() );
        }
        return $config;
    }

    protected function commandsContaining( ezcMailFakeImapServer $server, $needle )
    {
        return array_values( array_filter( $server->commands(), function ( $c ) use ( $needle ) { return strpos( $c, $needle ) !== false; } ) );
    }

    public function testServerSupportsIsCaseInsensitiveAndCached()
    {
        $server = $this->startServer( $this->moveConfig( 'IMAP4rev1 Move' ) );
        $imap = $this->createTransport( $server );
        $imap->authenticate( self::USER, self::PASSWORD );

        $this->assertTrue( $imap->serverSupports( 'move' ) );
        $this->assertTrue( $imap->serverSupports( 'MOVE' ) );
        $this->assertFalse( $imap->serverSupports( 'UIDPLUS' ) );
        $imap->disconnect();

        $this->assertCount( 1, $this->commandsContaining( $server, 'CAPABILITY' ) );
    }

    public function testMoveWithMoveCapability()
    {
        $server = $this->startServer( $this->moveConfig( 'IMAP4rev1 UIDPLUS MOVE' ) );
        $imap = $this->createTransport( $server, array( 'uidReferencing' => true ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );

        $this->assertTrue( $imap->moveMessages( '4', 'Archive' ) );
        $imap->disconnect();

        $this->assertSame( array( 'UID MOVE 4 "Archive"' ), $this->commandsContaining( $server, 'MOVE' ) );
        $this->assertSame( array(), $this->commandsContaining( $server, 'COPY' ) );
        $this->assertSame( array(), $this->commandsContaining( $server, 'STORE' ) );

        $state = $server->state();
        $this->assertSame( array( 7 ), array_column( $state['mailboxes']['INBOX']['messages'], 'uid' ) );
        $this->assertCount( 1, $state['mailboxes']['Archive']['messages'] );
    }

    public function testMoveWithoutMoveCapabilityCopiesAndFlags()
    {
        $server = $this->startServer( $this->moveConfig( 'IMAP4rev1 UIDPLUS' ) );
        $imap = $this->createTransport( $server, array( 'uidReferencing' => true ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );

        $this->assertTrue( $imap->moveMessages( '4', 'Archive' ) );
        $imap->disconnect();

        $commands = $server->commands();
        $copy = array_search( 'UID COPY 4 "Archive"', $commands, true );
        $store = array_search( 'UID STORE 4 +FLAGS (\\Deleted)', $commands, true );
        $this->assertNotFalse( $copy );
        $this->assertNotFalse( $store );
        $this->assertLessThan( $store, $copy );
        $this->assertSame( array(), $this->commandsContaining( $server, 'MOVE' ) );

        $state = $server->state();
        $inbox = $state['mailboxes']['INBOX']['messages'];
        $this->assertSame( array( 4, 7 ), array_column( $inbox, 'uid' ) );
        $this->assertContains( '\\Deleted', $inbox[0]['flags'] );
        $this->assertCount( 1, $state['mailboxes']['Archive']['messages'] );
    }

    public function testMoveToMissingMailboxThrowsBeforeFlagging()
    {
        $server = $this->startServer( $this->moveConfig( 'IMAP4rev1', false ) );
        $imap = $this->createTransport( $server, array( 'uidReferencing' => true ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );

        try
        {
            $imap->moveMessages( '4', 'Nowhere' );
            $this->fail( 'Expected exception not thrown' );
        }
        catch ( ezcMailTransportException $e )
        {
            $this->assertStringContainsString( 'Nowhere', $e->getMessage() );
        }
        $imap->disconnect();

        $this->assertSame( array(), $this->commandsContaining( $server, 'STORE' ) );
        $state = $server->state();
        $this->assertSame( array( '\\Seen' ), $state['mailboxes']['INBOX']['messages'][0]['flags'] );
    }

    public function testMoveBySequenceNumber()
    {
        $server = $this->startServer( $this->moveConfig( 'IMAP4rev1 MOVE' ) );
        $imap = $this->createTransport( $server );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX' );

        $imap->moveMessages( '1', 'Archive' );
        $imap->disconnect();

        $this->assertSame( array( 'MOVE 1 "Archive"' ), $this->commandsContaining( $server, 'MOVE' ) );
    }

    public function testMoveRequiresReadWriteSelection()
    {
        $imap = $this->createTransport( $this->startServer( $this->moveConfig( 'IMAP4rev1 MOVE' ) ) );
        $imap->authenticate( self::USER, self::PASSWORD );
        $imap->selectMailbox( 'INBOX', true );

        $this->expectException( ezcMailTransportException::class );
        $imap->moveMessages( '1', 'Archive' );
    }
}
