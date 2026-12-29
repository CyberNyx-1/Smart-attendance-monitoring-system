// SmartAttendance.exe: unpacks the bundled PHP and web app, runs them, and opens the dashboard.
// Built by build.ps1 with the C# compiler that is part of Windows (C# 5).
using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.IO.Compression;
using System.Net;
using System.Net.Sockets;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Threading;
using System.Windows.Forms;

[assembly: AssemblyTitle("SmartAttendance")]
[assembly: AssemblyProduct("SmartAttendance")]
[assembly: AssemblyVersion("2.0.0.0")]

static class Program
{
    static readonly string Home = Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "SmartAttendance");
    public static readonly string DataDir = Path.Combine(Home, "data");
    static readonly string AppDir = Path.Combine(Home, "app");

    [STAThread]
    static void Main(string[] args)
    {
        Application.EnableVisualStyles();
        bool first;
        using (new Mutex(true, "Local\\SmartAttendance", out first))
        {
            if (!first)
            {
                MessageBox.Show("SmartAttendance is already running. Look for its window in the taskbar.", "SmartAttendance");
                return;
            }
            try
            {
                Unpack();
                Directory.CreateDirectory(DataDir);
                using (var server = new Server())
                {
                    server.Start();
                    bool openBrowser = Array.IndexOf(args, "--no-browser") < 0;
                    Application.Run(new MainWindow(server, openBrowser));
                }
            }
            catch (Exception e)
            {
                MessageBox.Show("SmartAttendance could not start.\n\n" + e.Message, "SmartAttendance",
                    MessageBoxButtons.OK, MessageBoxIcon.Error);
            }
        }
    }

    // Unpacks only when this exe differs from the one that was unpacked last. The folder stays the
    // same, so Windows Firewall asks for permission once. The data folder is never touched.
    static void Unpack()
    {
        using (var zip = Assembly.GetExecutingAssembly().GetManifestResourceStream("payload.zip"))
        using (var sha = SHA256.Create())
        {
            string version = BitConverter.ToString(sha.ComputeHash(zip));
            string marker = Path.Combine(AppDir, "version.txt");
            if (File.Exists(marker) && File.ReadAllText(marker) == version) return;

            if (Directory.Exists(AppDir)) Directory.Delete(AppDir, true);
            zip.Position = 0;
            new ZipArchive(zip).ExtractToDirectory(AppDir);
            File.WriteAllText(marker, version);
        }
    }

    public static ProcessStartInfo Php(string arguments)
    {
        string php = Path.Combine(AppDir, "php");
        var info = new ProcessStartInfo(Path.Combine(php, "php.exe"),
            string.Format("-c \"{0}\" -d extension_dir=\"{1}\" {2}", Path.Combine(php, "php.ini"), Path.Combine(php, "ext"), arguments));
        info.WorkingDirectory = Path.Combine(AppDir, "www");
        info.UseShellExecute = false;
        info.CreateNoWindow = true;
        info.EnvironmentVariables["ATTENDANCE_DATA_DIR"] = DataDir;
        return info;
    }
}

/// <summary>The PHP web server process.</summary>
sealed class Server : IDisposable
{
    public int Port { get; private set; }
    public string Url { get { return "http://127.0.0.1:" + Port + "/QR/index.php"; } }
    public event EventHandler Stopped;

    Process process;
    readonly KillOnClose job = new KillOnClose();

    public void Start()
    {
        Port = FindFreePort();
        process = new Process();
        process.StartInfo = Program.Php("-S 0.0.0.0:" + Port + " -t . router.php");
        process.EnableRaisingEvents = true;
        process.Exited += delegate { var handler = Stopped; if (handler != null) handler(this, EventArgs.Empty); };
        process.Start();
        job.Add(process);

        for (int i = 0; i < 100; i++)
        {
            if (process.HasExited) throw new Exception("The web server stopped right away (code " + process.ExitCode + ").");
            try
            {
                using (new TcpClient("127.0.0.1", Port)) return;
            }
            catch (SocketException) { Thread.Sleep(100); }
        }
        throw new Exception("The web server did not answer.");
    }

    static int FindFreePort()
    {
        for (int port = 8080; port < 8100; port++)
        {
            var listener = new TcpListener(IPAddress.Any, port);
            listener.ExclusiveAddressUse = true;
            try
            {
                listener.Start();
                listener.Stop();
                return port;
            }
            catch (SocketException) { }
        }
        throw new Exception("Ports 8080 to 8099 are all in use.");
    }

    public void Dispose()
    {
        Stopped = null;
        if (process != null && !process.HasExited) process.Kill();
        job.Dispose();
    }
}

/// <summary>A Windows job that ends the web server with us, even if this program crashes.</summary>
sealed class KillOnClose : IDisposable
{
    IntPtr handle;

    public KillOnClose()
    {
        handle = CreateJobObject(IntPtr.Zero, null);
        var info = new ExtendedLimits();
        info.Basic.LimitFlags = 0x2000; // JOB_OBJECT_LIMIT_KILL_ON_JOB_CLOSE
        SetInformationJobObject(handle, 9, ref info, Marshal.SizeOf(info));
    }

    public void Add(Process process) { AssignProcessToJobObject(handle, process.Handle); }

    public void Dispose()
    {
        if (handle != IntPtr.Zero) CloseHandle(handle);
        handle = IntPtr.Zero;
    }

    [StructLayout(LayoutKind.Sequential)]
    struct BasicLimits
    {
        public long ProcessTime, JobTime;
        public uint LimitFlags;
        public UIntPtr MinWorkingSet, MaxWorkingSet;
        public uint ActiveProcesses;
        public UIntPtr Affinity;
        public uint PriorityClass, SchedulingClass;
    }

    [StructLayout(LayoutKind.Sequential)]
    struct ExtendedLimits
    {
        public BasicLimits Basic;
        public ulong Io1, Io2, Io3, Io4, Io5, Io6;
        public UIntPtr ProcessMemory, JobMemory, PeakProcessMemory, PeakJobMemory;
    }

    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)]
    static extern IntPtr CreateJobObject(IntPtr security, string name);
    [DllImport("kernel32.dll")]
    static extern bool SetInformationJobObject(IntPtr job, int type, ref ExtendedLimits info, int size);
    [DllImport("kernel32.dll")]
    static extern bool AssignProcessToJobObject(IntPtr job, IntPtr process);
    [DllImport("kernel32.dll")]
    static extern bool CloseHandle(IntPtr handle);
}

sealed class MainWindow : Form
{
    static readonly Color Green = Color.FromArgb(0, 100, 0);

    public MainWindow(Server server, bool openBrowser)
    {
        Text = "SmartAttendance";
        Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
        Font = new Font("Segoe UI", 10);
        SuspendLayout();
        AutoScaleDimensions = new SizeF(96, 96); // sizes below are for 100% display scaling
        AutoScaleMode = AutoScaleMode.Dpi;
        ClientSize = new Size(400, 250);
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        BackColor = Color.White;

        var status = new Label { Text = "Running on port " + server.Port, ForeColor = Green, Font = new Font("Segoe UI", 14, FontStyle.Bold), Location = new Point(20, 18), AutoSize = true };
        var hint = new Label { Text = "Closing this window stops check-ins.", Location = new Point(22, 52), Size = new Size(360, 24) };
        Controls.Add(status);
        Controls.Add(hint);

        AddButton("Open dashboard", 88, delegate { Process.Start(server.Url); });
        AddButton("Forgot password", 138, delegate { using (var form = new PasswordWindow()) form.ShowDialog(this); });
        AddButton("Open data folder (back this up)", 188, delegate { Process.Start(Program.DataDir); });

        ResumeLayout(true);

        server.Stopped += delegate
        {
            if (IsHandleCreated) BeginInvoke((Action)delegate
            {
                status.Text = "The server has stopped";
                status.ForeColor = Color.Firebrick;
                hint.Text = "Close this window and start SmartAttendance again.";
            });
        };
        if (openBrowser) Shown += delegate { Process.Start(server.Url); };
    }

    void AddButton(string text, int top, EventHandler click)
    {
        var button = new Button { Text = text, Location = new Point(20, top), Size = new Size(360, 40), FlatStyle = FlatStyle.Flat, ForeColor = Green };
        button.Click += click;
        Controls.Add(button);
    }
}

/// <summary>Sets a new password. Whoever sits at this PC already has access to the data files.</summary>
sealed class PasswordWindow : Form
{
    public PasswordWindow()
    {
        Text = "Set a new password";
        Font = new Font("Segoe UI", 10);
        SuspendLayout();
        AutoScaleDimensions = new SizeF(96, 96); // sizes below are for 100% display scaling
        AutoScaleMode = AutoScaleMode.Dpi;
        ClientSize = new Size(340, 190);
        FormBorderStyle = FormBorderStyle.FixedDialog;
        MaximizeBox = MinimizeBox = false;
        StartPosition = FormStartPosition.CenterParent;

        var username = new TextBox { Location = new Point(20, 38), Width = 300 };
        var password = new TextBox { Location = new Point(20, 96), Width = 300, UseSystemPasswordChar = true };
        var save = new Button { Text = "Save", Location = new Point(220, 140), Size = new Size(100, 34) };
        Controls.Add(new Label { Text = "Username", Location = new Point(18, 16), AutoSize = true });
        Controls.Add(username);
        Controls.Add(new Label { Text = "New password (at least 10 characters)", Location = new Point(18, 74), AutoSize = true });
        Controls.Add(password);
        Controls.Add(save);
        AcceptButton = save;
        ResumeLayout(true);

        save.Click += delegate
        {
            // The name goes on a command line, so only allow what usernames may contain.
            if (!System.Text.RegularExpressions.Regex.IsMatch(username.Text, "^[A-Za-z0-9._-]+$"))
            {
                MessageBox.Show(this, "Enter your username.", Text);
                return;
            }
            var info = Program.Php("QR\\bin\\reset-password.php " + username.Text);
            info.RedirectStandardInput = info.RedirectStandardError = true;
            using (var process = Process.Start(info))
            {
                byte[] line = new System.Text.UTF8Encoding(false).GetBytes(password.Text + "\n");
                process.StandardInput.BaseStream.Write(line, 0, line.Length);
                process.StandardInput.Close();
                string output = process.StandardError.ReadToEnd();
                process.WaitForExit();
                bool ok = process.ExitCode == 0;
                MessageBox.Show(this, ok ? "Password changed." : output, Text);
                if (ok) Close();
            }
        };
    }
}
