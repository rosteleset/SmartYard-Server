<?php

    /**
     * backends extfs namespace
     */

    namespace backends\extfs {

        class internal extends extfs {

            /**
             * @inheritDoc
             */

            public function putFile($uuid, $stream) {
                $id = md5((string)$uuid);

                $path = @$this->config["backends"]["extfs"]["path"] ?: "/tmp/extfs";
                $path_rights = octdec(@(int)$this->config["backends"]["extfs"]["path_rights"] ?: 777);
                $file_rights = octdec(@(int)$this->config["backends"]["extfs"]["file_rights"] ?: 777);

                if ($path[strlen($path) - 1] != "/") {
                    $path .= "/";
                }

                $path .= $id[0] . "/";
                $path .= $id[1] . "/";

                if (!file_exists($path)) {
                    mkdir($path, $path_rights, true);
                }

                $path .= $id;

                $file = fopen($path, "w");

                $s = 0;

                while (!feof($stream)) {
                    $s += fwrite($file, fread($stream, 1024 * 1024));
                }

                fclose($file);

                chmod($path, $file_rights);

                return $s;
            }

            /**
             * @inheritDoc
             */

            public function getFile($uuid) {
                $id = md5((string)$uuid);

                $path = @$this->config["backends"]["extfs"]["path"] ?: "/tmp/extfs";

                if ($path[strlen($path) - 1] != "/") {
                    $path .= "/";
                }

                $path .= $id[0] . "/";
                $path .= $id[1] . "/";

                $path .= $id;

                if (file_exists($path)) {
                    return fopen($path, "r") ?: throw new \RuntimeException("Cannot read extfs file: $uuid");
                } else {
                    return false;
                }
            }

            /**
             * @inheritDoc
             */

            public function deleteFile($uuid) {
                $id = md5((string)$uuid);

                $path = @$this->config["backends"]["extfs"]["path"] ?: "/tmp/extfs";

                if ($path[strlen($path) - 1] != "/") {
                    $path .= "/";
                }

                $path .= $id[0] . "/";
                $path .= $id[1] . "/";

                $path .= $id;

                if (file_exists($path)) {
                    return unlink($path);
                } else {
                    return false;
                }
            }

            /**
             * @inheritDoc
             */

            public function cleanup() {
                $files = loadBackend("files");
                $path = @$this->config["backends"]["extfs"]["path"] ?: "/tmp/extfs";

                $c = 0;

                if ($files && file_exists($path)) {
                    $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path));
                    foreach ($iterator as $info) {
                        $uuid = $info->getFilename();
                        if ($info->isFile() && !count($files->searchFiles([ "metadata.md5id" => $uuid ]))) {
                            echo "unused file found $uuid\n";
                            $c++;
                            unlink($info->getPath() . "/" . $uuid);
                        }
                    }
                }

                return $c;
            }

            /**
             * @inheritDoc
             */

            public function cliUsage() {
                $usage = parent::cliUsage();

                if (!@$usage["maintenance"]) {
                    $usage["maintenance"] = [];
                }

                $usage["maintenance"]["cleanup"] = [
                    "description" => "Cleanup incorrectly deleted files",
                ];

                return $usage;
            }

            /**
             * @inheritDoc
             */

            public function cli($args) {
                if (array_key_exists("--cleanup", $args)) {
                    $c = $this->cleanup();

                    echo "$c files deleted\n";

                    exit(0);
                }

                parent::cli($args);
            }
        }
    }
