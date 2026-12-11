<?php

namespace Maestroerror;

class HeicToJpg {

    /**
     * Stores binary content of JPG file
     */
    private string $binary;

    /**
     * Stores converted JPG file location
     */
    private string $jpg;

    /**
     * Executable file name from bin folder
     */
    protected string $exeName = "heicToJpg";

    /**
     * OS of server
     */
    protected string $os = "linux";

    /**
     * Architecture of server
     */
    protected string $arch = "amd64";

    /**
     * Force arm64
     */
    protected bool $forceArm = false;

    /**
     * Location of the "heif-converter-image" package's executable
     */
    protected string $libheifConverterLocation = "";

    protected string $libheifOutput = "";

    /**
     * Takes full location of file as a string
     */
    public function convertImage(string $source): self {
        $this->checkLinuxOS();
        $this->processImage($source);
        $this->extractBinary();
        return $this;
    }

    /**
     * The same as convertImage but for MacOS users
     */
    public function convertImageMac(string $source, string $arch = "amd64"): self {
        $this->setDarwinExe($arch);
        $this->processImage($source);
        $this->extractBinary();
        return $this;
    }

    /**
     * Saves JPG file as $path (Full location is preferable)
     */
    public function saveAs(string $path): bool {
        file_put_contents($path, $this->binary);
        return $this->exit();
    }

    /**
     * Removes temporary JPG file and returns its content (binary)
     */
    public function get(): string {
        $this->exit();
        return $this->binary;
    }
    
    public function setConverterLocation(string $path): self {
        $this->libheifConverterLocation = $path;
        return $this;
    }

    /**
     * Checks is used on macOS or not
     */
    public function checkMacOS(): self {
        $os = strtolower(php_uname('s'));
        $arch = strtolower(php_uname('m'));

        if (self::stringContains($os, 'macos')
            || self::stringContains($os, 'os x')
            || self::stringContains($os, 'darwin')
            || self::stringContains($os, 'macintosh')
        ) {
            $this->os = "darwin";
        }

        if (self::stringContains($arch, "x86_64") || self::stringContains($arch, "amd64")) {
            $this->arch = "amd64";
        }

        if (self::stringContains($arch, "arm")) {
            $this->arch = "arm64";
        }

        $this->checkDarwinExe();

        return $this;
    }

    public function checkLinuxOS(): self {
        $os = strtolower(php_uname('s'));
        $arch = strtolower(php_uname('m'));

        if (self::stringContains($os, 'linux')) {
            $this->os = "linux";
        }

        if (self::stringContains($arch, "aarch64") || self::stringContains($arch, "arm64")){
            $this->arch = "arm64";
        }

        // Fix for the Debian (10/11 Versions), visit the issue for more info (https://github.com/MaestroError/php-heic-to-jpg/issues/22)
        if ($this->forceArm) {
            $this->arch = "arm64";
        }

        $this->checkLinuxExe();

        return $this;
    }

    public function checkWindowsOS(): self {
        $os = strtolower(php_uname('s'));

        if (self::stringContains($os, 'windows') || self::stringContains($os, 'win')) {
            $this->os = "windows";
        }

        $this->checkWindowsExe();
        
        return $this;
    }

    public function checkOS($forceArm = false): self {
        $this->forceArm = $forceArm;
        return $this->checkWindowsOS()->checkLinuxOS()->checkMacOS();
    }

    /**
     * Runs heicToJpg CLI tool to convert file
     */
    protected function processImage(string $source): void {
        if (strpos($source, "\0") !== false || realpath($source) === false || !is_file($source)) {
            throw new \RuntimeException('HEIC source must be an existing regular file');
        }

        // On Windows the converter is started through cmd.exe (see runConverter()). A path that
        // cmd.exe could interpret is never put on the command line: the file is copied to a
        // temporary file with a generated name first.
        $workSource = $source;
        $temporarySource = null;
        if (self::isWindows() && !self::isSafeWindowsArgument($source)) {
            $temporarySource = self::createTemporaryCopy($source);
            $workSource = $temporarySource;
        }

        try {
            $newFileName = $workSource . "-" . uniqid(rand(), true);
            $command = [__DIR__.'/../bin/'.$this->exeName, $workSource, $newFileName];
            $output = $this->runConverter($command);
            if (is_file($newFileName) && strpos($output, 'JPG: --' . $newFileName . '--') !== false) {
                $this->jpg = $newFileName;
                return;
            }

            if (is_file($newFileName)) {
                unlink($newFileName);
            }

            $this->libheifOutput = "";
            if (!$this->tryToConvertWithLibheif($workSource, $newFileName)) {
                throw new \RuntimeException("Couldn't convert HEIC to JPG: '" . trim($output)
                    . "' | Bin used: '" . $this->exeName . "' HEIC: '" . $source
                    . "' Command arguments: '" . json_encode($command)
                    . "' Output from heif-converter-image exe: " . trim($this->libheifOutput));
            }
        } finally {
            if ($temporarySource !== null && is_file($temporarySource)) {
                unlink($temporarySource);
            }
        }
    }

    protected function tryToConvertWithLibheif(string $source, string $newFile): bool {
        // ./vendor/bin/heif-converter-linux heic input.heic output.png
        if (empty($this->libheifConverterLocation)) {
            $this->libheifConverterLocation = dirname(__DIR__, 2) . '/heif-converter/bin/heif-converter-' . $this->os;
        }
        // Resolve relative executable paths before proc_open can search PATH.
        $converter = realpath($this->libheifConverterLocation);
        if ($converter === false || !is_file($converter)) {
            return false;
        }

        $newFile = $newFile . ".jpg";
        $this->libheifOutput = $this->runConverter([$converter, 'heic', $source, $newFile]);
        if (!is_file($newFile)) {
            return false;
        }

        $this->jpg = $newFile;
        return true;
    }

    /**
     * Runs the converter and returns its combined stdout/stderr.
     *
     * On Linux/macOS the arguments are passed directly to the executable with proc_open(),
     * without shell interpretation.
     *
     * On Windows proc_open() cannot be used: it starts the child with CreateProcessW(), which
     * under IIS FastCGI with fastcgi.impersonate=1 creates a process that cannot access its own
     * token (the bundled Go binary crashes with 0xC0000005, other setups fail to start it at
     * all). exec()/popen() use CreateProcessAsUserW() with the impersonation token and work, but
     * go through "cmd.exe /s /c". Therefore every argument is checked to survive
     * escapeshellarg() unchanged (no '"', '%', '!' and no control characters) and is passed as a
     * double-quoted string, where cmd.exe metacharacters such as & | < > ^ are literal.
     */
    private function runConverter(array $command): string {
        if (self::isWindows()) {
            $commandLine = self::buildWindowsCommandLine($command);
            if ($commandLine === null) {
                return 'Could not start HEIC converter: path contains characters unsafe for cmd.exe';
            }

            $outputLines = [];
            $resultCode = 0;
            $result = @exec($commandLine . ' 2>&1', $outputLines, $resultCode);
            if ($result === false) {
                return 'Could not start HEIC converter' . self::lastErrorSuffix();
            }

            return implode("\n", $outputLines);
        }

        error_clear_last();
        $process = @proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['redirect', 1],
        ], $pipes, null, null, ['bypass_shell' => true]);

        if (!is_resource($process)) {
            return 'Could not start HEIC converter' . self::lastErrorSuffix();
        }

        fclose($pipes[0]);
        try {
            $output = stream_get_contents($pipes[1]);
        } finally {
            fclose($pipes[1]);
            // The bundled Go converter exits with 1 even after success.
            // Retain the existing output-based success detection.
            proc_close($process);
        }

        return $output === false ? '' : $output;
    }

    /**
     * Builds a cmd.exe command line from arguments, or returns null when an argument
     * cannot be passed safely (it would be altered by escapeshellarg() on Windows).
     *
     * @param string[] $arguments
     */
    public static function buildWindowsCommandLine(array $arguments): ?string {
        $quoted = [];
        foreach ($arguments as $argument) {
            if (!self::isSafeWindowsArgument($argument)) {
                return null;
            }
            $quoted[] = '"' . $argument . '"';
        }

        return implode(' ', $quoted);
    }

    /**
     * True when the argument can be placed inside double quotes on a cmd.exe command line
     * without any character being interpreted: no quote, no %/! expansion, no control
     * characters (a line break ends the command) and no trailing backslash (it would escape
     * the closing quote for the program's argument parser).
     */
    public static function isSafeWindowsArgument(string $argument): bool {
        return $argument !== ''
            && strpbrk($argument, "\"%!") === false
            && preg_match('/[\x00-\x1F\x7F]/', $argument) === 0
            && substr($argument, -1) !== '\\';
    }

    /**
     * Copies the source to a temporary file with a generated, cmd.exe-safe name.
     */
    private static function createTemporaryCopy(string $source): string {
        $directory = rtrim(sys_get_temp_dir(), '\\/');
        $temporary = $directory . DIRECTORY_SEPARATOR . 'heic-' . bin2hex(random_bytes(16)) . '.heic';
        if (!self::isSafeWindowsArgument($temporary)) {
            throw new \RuntimeException('HEIC source path contains characters that cannot be passed to the converter and the temporary directory is not usable either');
        }
        if (!@copy($source, $temporary)) {
            throw new \RuntimeException('Could not create a temporary copy of the HEIC source' . self::lastErrorSuffix());
        }

        return $temporary;
    }

    private static function lastErrorSuffix(): string {
        $error = error_get_last();
        return $error !== null ? ': ' . $error['message'] : '';
    }

    private static function isWindows(): bool {
        return DIRECTORY_SEPARATOR === '\\';
    }

    /**
     * Read the content of file
     */
    protected function extractBinary(): void {
        $this->binary = file_get_contents($this->jpg) ?: '';
    }

    /**
     * Removes converted JPG file
     *
     * @throws \Exception if JPG file does not exist
     */
    private function exit(): bool {
        if(file_exists($this->jpg)) {
            unlink($this->jpg);
            return true;
        } else {
            throw new \Exception("JPG doesn't exist");
        }
    }

    private function checkLinuxExe(): void
    {
        if ($this->os == "linux" && $this->arch == "arm64") {
            $this->exeName = "php-heic-to-jpg-linux-arm64";
        }
    }

    private function checkWindowsExe(): void
    {
        if ($this->os == "windows") {
            $this->exeName = "heicToJpg.exe";
        }
    }

    /**
     * Check os and arch properties to set executable name correctly
     */
    private function checkDarwinExe(): void {
        if ($this->os == "darwin" && $this->arch == "amd64") {
            $this->exeName = "php-heic-to-jpg-darwin-amd64";
        }
        if ($this->os == "darwin" && $this->arch == "arm64") {
            $this->exeName = "php-heic-to-jpg-darwin-arm64";
        }
    }

    /**
     * Sets macOS executable by architecture
     */
    private function setDarwinExe(string $arch): void {
        if ($arch == "arm64") {
            $this->exeName = "php-heic-to-jpg-darwin-arm64";
        } else {
            $this->exeName = "php-heic-to-jpg-darwin-amd64";
        }
    }

    public static function convert(string $source, string $converterPath = "", $forceArm = false): self
    {
        return (new self)
            ->checkOS($forceArm)
            ->setConverterLocation($converterPath)
            ->convertImage($source);
    }

    public static function convertOnMac(string $source, string $arch = "amd64", string $converterPath = ""): self
    {
        return (new self)->setConverterLocation($converterPath)->convertImageMac($source, $arch);
    }

    public static function convertFromUrl(string $url, string $converterPath = "", $forceArm = false): self {
        // Download image
        $newFileName = "HTTP" . "-" . uniqid(rand(), true);
        file_put_contents($newFileName, file_get_contents($url));
        // Convert image
        $object = (new self)
            ->checkOS($forceArm)
            ->setConverterLocation($converterPath)
            ->convertImage($newFileName);

        // Remove downloaded image
        unlink($newFileName);

        // Return converted object
        return $object;
    }

    /**
     * Check if file is in HEIC format.
     */
    public static function isHeic(string $path): bool
    {
        $h = fopen($path, 'rb');
        $f = fread($h, 12);
        fclose($h);
        $magicNumber = strtolower(trim(substr($f, 8)));

        $heicMagicNumbers = [
            'heic', // official
            'mif1', // unofficial but can be found in the wild
            'ftyp', // 10bit images, or anything that uses h265 with range extension
            'hevc', // brands for image sequences
            'hevx', // brands for image sequences
            'heim', // multiview
            'heis', // scalable
            'hevm', // multiview sequence
            'hevs', // multiview sequence
        ];

        if (in_array($magicNumber, $heicMagicNumbers)) {
            return true;
        }

        return false;
    }

    private static function stringContains(string $haystack, string $needle): bool
    {
        return strpos($haystack, $needle) !== false;
    }
}
