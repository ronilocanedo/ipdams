#!/bin/sh
set -eu
mariadb-dump -uroot --single-transaction ipdams_management_qa > /tmp/synthetic-identity.sql
mariadb -uroot -e 'CREATE DATABASE ipdams_management_qa_restore'
mariadb -uroot ipdams_management_qa_restore < /tmp/synthetic-identity.sql
