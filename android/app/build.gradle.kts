plugins {
    id("com.android.application")
}

android {
    namespace = "com.smartattendance.app"
    compileSdk = 37

    defaultConfig {
        applicationId = "com.smartattendance.app"
        minSdk = 26
        // From 37 on, Android blocks the classroom PC's address unless each student grants a local network permission.
        targetSdk = 36
        versionCode = 3
        versionName = "2.1"
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

dependencies {
    implementation("androidx.appcompat:appcompat:1.8.0")
    implementation("com.google.android.material:material:1.14.0")
    implementation("androidx.constraintlayout:constraintlayout:2.2.2")
    implementation("com.journeyapps:zxing-android-embedded:4.3.0")
    implementation("com.squareup.okhttp3:okhttp:5.5.1")
    testImplementation("junit:junit:4.13.2")
}
